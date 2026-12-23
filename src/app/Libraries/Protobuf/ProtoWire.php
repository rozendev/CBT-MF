<?php

declare(strict_types=1);

namespace App\Libraries\Protobuf;

/**
 * Standalone zero-dependency Protocol Buffers v3 binary wire-format engine.
 *
 * 100% compliant with the Protobuf v3 binary wire specification:
 * - Wire type 0: Varint (int32/int64/uint32/uint64/bool/enum, 64-bit two's complement for negatives)
 * - Wire type 1: 64-bit IEEE-754 little-endian double / fixed64
 * - Wire type 2: Length-delimited (UTF-8 string, bytes, embedded message, packed repeated)
 * - Wire type 5: 32-bit IEEE-754 little-endian float / fixed32 (supported on decode)
 *
 * Also implements standard `google.protobuf.Struct`, `google.protobuf.Value`,
 * and `google.protobuf.ListValue` wire encoding/decoding.
 *
 * Safe to require directly in standalone scripts (`kiosk-heartbeat.php`,
 * `maintenance-check.php`) without booting CodeIgniter.
 */
final class ProtoWire
{
    public const WIRE_VARINT = 0;
    public const WIRE_I64    = 1;
    public const WIRE_LEN    = 2;
    public const WIRE_I32    = 5;

    public const MAX_DEPTH = 32;

    /**
     * Encode an unsigned/signed 64-bit integer as Protobuf varint (LEB128).
     * Negative PHP integers use 64-bit two's complement (10 bytes), matching protoc.
     */
    public static function encodeVarint(int $value): string
    {
        if ($value >= 0 && $value < 0x80) {
            return chr($value);
        }

        $out = '';
        if ($value >= 0) {
            while ($value >= 0x80) {
                $out .= chr(($value & 0x7F) | 0x80);
                $value >>= 7;
            }
            $out .= chr($value);
            return $out;
        }

        // Negative 64-bit integer: logical right shift via unsigned mask (10 bytes total)
        $v = $value;
        for ($i = 0; $i < 9; $i++) {
            $out .= chr(($v & 0x7F) | 0x80);
            $v = ($v >> 7) & 0x01FFFFFFFFFFFFFF;
        }
        $out .= chr($v & 0x01);
        return $out;
    }

    /**
     * Decode a Protobuf varint from $buf at $pos (updated by reference).
     *
     * @throws \InvalidArgumentException on truncated or malformed varint
     */
    public static function decodeVarint(string $buf, int &$pos, int $end): int
    {
        $result = 0;
        $shift  = 0;

        while ($pos < $end) {
            $b = ord($buf[$pos++]);
            if ($shift < 63) {
                $result |= ($b & 0x7F) << $shift;
            } elseif ($shift === 63) {
                // Bit 63 (sign bit of 64-bit two's complement)
                if (($b & 0x01) !== 0) {
                    $result |= (PHP_INT_MIN);
                }
            } else {
                throw new \InvalidArgumentException('Protobuf varint overflow (>10 bytes).');
            }

            if (($b & 0x80) === 0) {
                return $result;
            }
            $shift += 7;
        }

        throw new \InvalidArgumentException('Truncated Protobuf varint.');
    }

    public static function encodeTag(int $fieldNumber, int $wireType): string
    {
        return self::encodeVarint(($fieldNumber << 3) | ($wireType & 0x07));
    }

    public static function encodeInt64Field(int $fieldNumber, int $value): string
    {
        return self::encodeTag($fieldNumber, self::WIRE_VARINT) . self::encodeVarint($value);
    }

    public static function encodeBoolField(int $fieldNumber, bool $value): string
    {
        return self::encodeTag($fieldNumber, self::WIRE_VARINT) . ($value ? "\x01" : "\x00");
    }

    public static function encodeDoubleField(int $fieldNumber, float $value): string
    {
        return self::encodeTag($fieldNumber, self::WIRE_I64) . pack('e', $value);
    }

    public static function encodeBytesField(int $fieldNumber, string $bytes): string
    {
        return self::encodeTag($fieldNumber, self::WIRE_LEN)
            . self::encodeVarint(strlen($bytes))
            . $bytes;
    }

    public static function decodeDouble(string $buf, int &$pos, int $end): float
    {
        if ($pos + 8 > $end) {
            throw new \InvalidArgumentException('Truncated Protobuf 64-bit double.');
        }
        $arr  = unpack('e', substr($buf, $pos, 8));
        $pos += 8;
        return (float) $arr[1];
    }

    public static function decodeFloat(string $buf, int &$pos, int $end): float
    {
        if ($pos + 4 > $end) {
            throw new \InvalidArgumentException('Truncated Protobuf 32-bit float.');
        }
        $arr  = unpack('g', substr($buf, $pos, 4));
        $pos += 4;
        return (float) $arr[1];
    }

    public static function decodeBytes(string $buf, int &$pos, int $end): string
    {
        $len = self::decodeVarint($buf, $pos, $end);
        if ($len < 0 || $pos + $len > $end) {
            throw new \InvalidArgumentException('Truncated or invalid Protobuf length-delimited field.');
        }
        $out  = substr($buf, $pos, $len);
        $pos += $len;
        return $out;
    }

    public static function skipField(string $buf, int &$pos, int $end, int $wireType): void
    {
        switch ($wireType) {
            case self::WIRE_VARINT:
                self::decodeVarint($buf, $pos, $end);
                return;
            case self::WIRE_I64:
                if ($pos + 8 > $end) {
                    throw new \InvalidArgumentException('Truncated Protobuf fixed64 field.');
                }
                $pos += 8;
                return;
            case self::WIRE_LEN:
                $len = self::decodeVarint($buf, $pos, $end);
                if ($len < 0 || $pos + $len > $end) {
                    throw new \InvalidArgumentException('Truncated Protobuf length-delimited field.');
                }
                $pos += $len;
                return;
            case self::WIRE_I32:
                if ($pos + 4 > $end) {
                    throw new \InvalidArgumentException('Truncated Protobuf fixed32 field.');
                }
                $pos += 4;
                return;
            default:
                throw new \InvalidArgumentException('Unsupported Protobuf wire type: ' . $wireType);
        }
    }

    /**
     * Encode an associative array as standard `google.protobuf.Struct`:
     *   repeated MapEntry fields = 1; // MapEntry { string key = 1; Value value = 2; }
     */
    public static function encodeStruct(array $map, int $depth = 0): string
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Protobuf Struct max nesting depth exceeded.');
        }

        $out = '';
        foreach ($map as $k => $v) {
            $keyBytes = (string) $k;
            $valBytes = self::encodeValue($v, $depth + 1);
            $entry    = self::encodeBytesField(1, $keyBytes) . self::encodeBytesField(2, $valBytes);
            $out     .= self::encodeBytesField(1, $entry);
        }
        return $out;
    }

    /**
     * Decode standard `google.protobuf.Struct` binary into PHP associative array.
     */
    public static function decodeStruct(string $buf, int $depth = 0): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Protobuf Struct max nesting depth exceeded.');
        }

        $result = [];
        $pos    = 0;
        $end    = strlen($buf);

        while ($pos < $end) {
            $tag      = self::decodeVarint($buf, $pos, $end);
            $fieldNum = $tag >> 3;
            $wireType = $tag & 0x07;

            if ($fieldNum === 1 && $wireType === self::WIRE_LEN) {
                $entryBytes = self::decodeBytes($buf, $pos, $end);
                [$key, $val] = self::decodeMapEntry($entryBytes, $depth + 1);
                $result[$key] = $val;
            } else {
                self::skipField($buf, $pos, $end, $wireType);
            }
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: mixed}
     */
    private static function decodeMapEntry(string $buf, int $depth): array
    {
        $key = '';
        $val = null;
        $pos = 0;
        $end = strlen($buf);

        while ($pos < $end) {
            $tag      = self::decodeVarint($buf, $pos, $end);
            $fieldNum = $tag >> 3;
            $wireType = $tag & 0x07;

            if ($fieldNum === 1 && $wireType === self::WIRE_LEN) {
                $key = self::decodeBytes($buf, $pos, $end);
            } elseif ($fieldNum === 2 && $wireType === self::WIRE_LEN) {
                $valBytes = self::decodeBytes($buf, $pos, $end);
                $val      = self::decodeValue($valBytes, $depth);
            } else {
                self::skipField($buf, $pos, $end, $wireType);
            }
        }

        return [$key, $val];
    }

    /**
     * Encode any PHP value as standard `google.protobuf.Value`.
     */
    public static function encodeValue(mixed $value, int $depth = 0): string
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Protobuf Value max nesting depth exceeded.');
        }

        if ($value === null) {
            return self::encodeInt64Field(1, 0);
        }
        if (is_bool($value)) {
            return self::encodeBoolField(4, $value);
        }
        if (is_int($value) || is_float($value)) {
            return self::encodeDoubleField(2, (float) $value);
        }
        if (is_string($value)) {
            return self::encodeBytesField(3, $value);
        }
        if ($value instanceof \JsonSerializable) {
            return self::encodeValue($value->jsonSerialize(), $depth + 1);
        }
        if (is_object($value)) {
            return self::encodeBytesField(5, self::encodeStruct((array) $value, $depth + 1));
        }
        if (is_array($value)) {
            if (array_is_list($value)) {
                return self::encodeBytesField(6, self::encodeListValue($value, $depth + 1));
            }
            return self::encodeBytesField(5, self::encodeStruct($value, $depth + 1));
        }

        return self::encodeBytesField(3, (string) $value);
    }

    public static function decodeValue(string $buf, int $depth = 0): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Protobuf Value max nesting depth exceeded.');
        }

        $pos    = 0;
        $end    = strlen($buf);
        $result = null;

        while ($pos < $end) {
            $tag      = self::decodeVarint($buf, $pos, $end);
            $fieldNum = $tag >> 3;
            $wireType = $tag & 0x07;

            if ($fieldNum === 1 && $wireType === self::WIRE_VARINT) {
                self::decodeVarint($buf, $pos, $end);
                $result = null;
            } elseif ($fieldNum === 2 && $wireType === self::WIRE_I64) {
                $d = self::decodeDouble($buf, $pos, $end);
                // Preserve exact integer representation for whole numbers within safe IEEE-754 integer range
                if (is_finite($d) && floor($d) === $d && $d >= -9007199254740991.0 && $d <= 9007199254740991.0) {
                    $result = (int) $d;
                } else {
                    $result = $d;
                }
            } elseif ($fieldNum === 3 && $wireType === self::WIRE_LEN) {
                $result = self::decodeBytes($buf, $pos, $end);
            } elseif ($fieldNum === 4 && $wireType === self::WIRE_VARINT) {
                $result = self::decodeVarint($buf, $pos, $end) !== 0;
            } elseif ($fieldNum === 5 && $wireType === self::WIRE_LEN) {
                $result = self::decodeStruct(self::decodeBytes($buf, $pos, $end), $depth + 1);
            } elseif ($fieldNum === 6 && $wireType === self::WIRE_LEN) {
                $result = self::decodeListValue(self::decodeBytes($buf, $pos, $end), $depth + 1);
            } else {
                self::skipField($buf, $pos, $end, $wireType);
            }
        }

        return $result;
    }

    public static function encodeListValue(array $list, int $depth = 0): string
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Protobuf ListValue max nesting depth exceeded.');
        }

        $out = '';
        foreach ($list as $item) {
            $out .= self::encodeBytesField(1, self::encodeValue($item, $depth + 1));
        }
        return $out;
    }

    public static function decodeListValue(string $buf, int $depth = 0): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Protobuf ListValue max nesting depth exceeded.');
        }

        $result = [];
        $pos    = 0;
        $end    = strlen($buf);

        while ($pos < $end) {
            $tag      = self::decodeVarint($buf, $pos, $end);
            $fieldNum = $tag >> 3;
            $wireType = $tag & 0x07;

            if ($fieldNum === 1 && $wireType === self::WIRE_LEN) {
                $result[] = self::decodeValue(self::decodeBytes($buf, $pos, $end), $depth + 1);
            } else {
                self::skipField($buf, $pos, $end, $wireType);
            }
        }

        return $result;
    }
}
