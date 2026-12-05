<?php

declare(strict_types=1);

namespace Tests\Protobuf;

use App\Libraries\Protobuf\ProtoHttp;
use App\Libraries\Protobuf\ProtoSchema;
use App\Libraries\Protobuf\ProtoWire;
use App\Libraries\WebSocketServerHandler;
use CodeIgniter\HTTP\RequestInterface;
use PHPUnit\Framework\TestCase;
use Ratchet\ConnectionInterface;
use Ratchet\RFC6455\Messaging\Frame;

class ProtoWireAndSchemaTest extends TestCase
{
    public function testVarintRoundtripAcrossEdgeValues(): void
    {
        $values = [
            0,
            1,
            127,
            128,
            255,
            16384,
            1796515200123,
            -1,
            -42,
            -1000000,
            PHP_INT_MAX,
            PHP_INT_MIN,
        ];

        foreach ($values as $v) {
            $bin = ProtoWire::encodeVarint($v);
            $pos = 0;
            $decoded = ProtoWire::decodeVarint($bin, $pos, strlen($bin));
            $this->assertSame($v, $decoded, "Varint roundtrip failed for {$v}");
            $this->assertSame(strlen($bin), $pos);
        }
    }

    public function testStructRoundtripPreservesNestedTypesAndUtf8(): void
    {
        $input = [
            'text'    => 'Ujian Matematika — αβγ 🚀',
            'int_val' => 42,
            'neg_val' => -7,
            'float'   => 98.75,
            'bool_t'  => true,
            'bool_f'  => false,
            'empty'   => null,
            'list'    => [1, 'dua', false, ['nested' => 'ok']],
            'map'     => ['a' => 1, 'b' => ['c' => 'deep']],
        ];

        $bin     = ProtoWire::encodeStruct($input);
        $decoded = ProtoWire::decodeStruct($bin);

        $this->assertSame($input, $decoded);
    }

    public function testAllSchemasRoundtripWithTypedAndExtraFields(): void
    {
        $samples = [
            'ExamAutosaveRequest' => [
                'attempt_id'  => 12345,
                'question_id' => 99,
                'answer_id'   => 4,
                'answer_text' => 'Jawaban uraian lengkap',
                'is_flagged'  => true,
                'client_seq'  => 7,
                'client_ts'   => 1796515200999,
                'answers'     => ['1' => 'A', '2' => ['x', 'y']],
            ],
            'ExamInitResponse' => [
                'status'            => 'ok',
                'attempt_id'        => 55,
                'test_id'           => 9,
                'remaining_seconds' => 3599,
                'end_time_ms'       => 1796518800000,
                'server_time_ms'    => 1796515201000,
                'ws_token'          => 'abcdef0123456789abcdef0123456789',
                'saved_answers'     => ['10' => ['answer_id' => 3, 'flagged' => false]],
            ],
            'KioskHeartbeatRequest' => [
                'device_id'     => 'dev-01_test',
                'battery_level' => 84,
                'is_charging'   => true,
                'network_type'  => 'wifi',
                'app_version'   => '2.1.0',
                'dnd_status'    => 'on',
                'screen_pinned' => true,
                'token'         => '0123456789abcdef0123456789abcdef',
                'overlay_guard' => true,
            ],
            'KioskHeartbeatResponse' => [
                'ok'               => true,
                'status'           => 'ok',
                'server_time'      => 1796515200,
                'next_interval_ms' => 5000,
                'phase'            => 'in_exam',
            ],
            'WsFrame' => [
                'type'              => 'proctor_alert',
                'attempt_id'        => 77,
                'test_id'           => 12,
                'user_id'           => 88,
                'strike_count'      => 2,
                'max_strikes'       => 3,
                'full_name'         => 'Budi Santoso',
                'server_time_ms'    => 1796515200555,
                'pubsub_healthy'    => true,
                'custom_nested'     => ['source' => 'kiosk', 'tags' => ['cheat', 'blur']],
            ],
            'ProctorSnapshotResponse' => [
                'status'         => 'ok',
                'test_id'        => 12,
                'server_time_ms' => 1796515200123,
                'pubsub_healthy' => true,
                'students'       => [
                    ['user_id' => 1, 'name' => 'Ani', 'answered' => 15, 'online' => true],
                ],
            ],
        ];

        foreach ($samples as $schema => $payload) {
            $bin = ProtoSchema::encode($schema, $payload);
            $this->assertNotSame('', $bin, "Encoded bytes empty for {$schema}");
            // Verify hot-path typed field names do not appear as JSON keys on wire
            $this->assertStringNotContainsString('"attempt_id":', $bin);
            $decoded = ProtoSchema::decode($schema, $bin);
            $this->assertEquals($payload, $decoded, "Schema roundtrip mismatch for {$schema}");
        }
    }

    public function testMalformedWireBytesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // Tag for field 1 wire type 2 (length-delimited), claiming 99 bytes, but only 2 bytes present
        ProtoSchema::decode('ExamStatusResponse', "\x0A\x63ab");
    }

    public function testTypedPayloadIsSmallerThanJson(): void
    {
        $payload = [
            'attempt_id'  => 123456,
            'question_id' => 45,
            'answer_id'   => 3,
            'is_flagged'  => false,
            'client_seq'  => 19,
            'client_ts'   => 1796515200999,
        ];

        $protoBin = ProtoSchema::encode('ExamAutosaveRequest', $payload);
        $jsonStr  = (string) json_encode($payload);

        $this->assertLessThan(strlen($jsonStr), strlen($protoBin));
    }

    public function testWebSocketServerHandlerEmitsBinaryProtobufFrames(): void
    {
        $sentFrames = [];
        $conn       = new class ($sentFrames) implements ConnectionInterface {
            public int $resourceId = 9001;
            public object $httpRequest;
            /** @var array<int, mixed> */
            private array $log;

            public function __construct(array &$log)
            {
                $this->log         = &$log;
                $this->httpRequest = new class {
                    public function getUri(): object
                    {
                        return new class {
                            public function getQuery(): string
                            {
                                return 'ws_token=proto-test-token';
                            }
                        };
                    }
                };
            }

            public function send($data)
            {
                $this->log[] = $data;
                return $this;
            }

            public function close()
            {
            }
        };

        $fakeRedis = new class {
            public function get(string $key): \React\Promise\PromiseInterface
            {
                if ($key === \App\Libraries\WebSocketToken::studentTokenKey('proto-test-token')) {
                    return \React\Promise\resolve((string) json_encode([
                        'user_id'      => 101,
                        'attempt_id'   => 202,
                        'test_id'      => 5,
                        'auth_version' => 1,
                    ]));
                }
                if ($key === \App\Libraries\SessionInvalidation::stateKey(101)) {
                    return \React\Promise\resolve((string) json_encode([
                        'auth_version' => 1,
                        'cred_version' => 1,
                        'is_active'    => 1,
                        'role'         => 'siswa',
                    ]));
                }
                return \React\Promise\resolve(null);
            }

            public function setex(string $key, int $ttl, string $val): \React\Promise\PromiseInterface
            {
                return \React\Promise\resolve('OK');
            }

            public function hset(string $key, string $field, string $value): \React\Promise\PromiseInterface
            {
                return \React\Promise\resolve(1);
            }

            public function expire(string $key, int $ttl): \React\Promise\PromiseInterface
            {
                return \React\Promise\resolve(1);
            }
        };

        $handler = new WebSocketServerHandler($fakeRedis);
        $handler->onOpen($conn);

        $this->assertNotEmpty($sentFrames);
        $first = $sentFrames[0];
        $this->assertInstanceOf(Frame::class, $first);
        $this->assertSame(Frame::OP_BINARY, $first->getOpcode());

        $decoded = ProtoSchema::decode('WsFrame', $first->getPayload());
        $this->assertSame('connected', $decoded['event'] ?? null);
        $this->assertSame(202, $decoded['attempt_id'] ?? null);
    }

    public function testProtoHttpContentTypeCheck(): void
    {
        $makeReq = function (string $ct): RequestInterface {
            $mock = $this->createMock(RequestInterface::class);
            $mock->method('getHeaderLine')
                ->willReturnCallback(static fn (string $name): string => strtolower($name) === 'content-type' ? $ct : '');
            return $mock;
        };

        $this->assertTrue(ProtoHttp::hasProtobufContentType($makeReq('application/x-protobuf')));
        $this->assertTrue(ProtoHttp::hasProtobufContentType($makeReq('application/x-protobuf; charset=binary')));
        $this->assertFalse(ProtoHttp::hasProtobufContentType($makeReq('application/json')));
        $this->assertFalse(ProtoHttp::hasProtobufContentType($makeReq('')));
    }
}
