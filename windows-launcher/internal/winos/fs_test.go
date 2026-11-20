package winos

import (
	"os"
	"path/filepath"
	"testing"
)

func TestEnsureDirectoryJunctionPreservesExistingData(t *testing.T) {
	root := t.TempDir()
	srcWritable := filepath.Join(root, "src", "writable")
	dataWritable := filepath.Join(root, "data", "writable")

	// Seed files in src/writable (from zip) + existing user file in data/writable.
	if err := os.MkdirAll(filepath.Join(srcWritable, "logs"), 0o755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(srcWritable, "index.html"), []byte("seed-index"), 0o644); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(srcWritable, "logs", "keep.txt"), []byte("from-src"), 0o644); err != nil {
		t.Fatal(err)
	}

	if err := os.MkdirAll(filepath.Join(dataWritable, "logs"), 0o700); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(dataWritable, "logs", "keep.txt"), []byte("user-data"), 0o644); err != nil {
		t.Fatal(err)
	}

	if err := EnsureDirectoryJunction(srcWritable, dataWritable); err != nil {
		t.Fatalf("EnsureDirectoryJunction: %v", err)
	}

	// Seed file missing from data/ should have been copied.
	b, err := os.ReadFile(filepath.Join(srcWritable, "index.html"))
	if err != nil || string(b) != "seed-index" {
		t.Fatalf("seed file not migrated: got (%q, %v)", string(b), err)
	}

	// Existing user file in data/ must NOT be overwritten by src/.
	b2, err := os.ReadFile(filepath.Join(srcWritable, "logs", "keep.txt"))
	if err != nil || string(b2) != "user-data" {
		t.Fatalf("existing user data overwritten: got (%q, %v)", string(b2), err)
	}

	// Re-running EnsureDirectoryJunction must be idempotent.
	if err := EnsureDirectoryJunction(srcWritable, dataWritable); err != nil {
		t.Fatalf("second EnsureDirectoryJunction failed: %v", err)
	}
}

func TestRestrictDataDirACL(t *testing.T) {
	dir := filepath.Join(t.TempDir(), "data")
	if err := RestrictDataDirACL(dir); err != nil {
		t.Fatalf("RestrictDataDirACL: %v", err)
	}
	fi, err := os.Stat(dir)
	if err != nil {
		t.Fatalf("Stat: %v", err)
	}
	if !fi.IsDir() {
		t.Fatalf("expected directory")
	}
}
