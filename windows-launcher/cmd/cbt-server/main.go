package main

import (
	"context"
	"flag"
	"fmt"
	"os"
	"os/signal"
	"path/filepath"
	"syscall"
	"time"

	"cbt-mf/windows-launcher/internal/adminui"
	"cbt-mf/windows-launcher/internal/config"
	"cbt-mf/windows-launcher/internal/supervisor"
	"cbt-mf/windows-launcher/internal/winos"
)

const (
	serviceName        = "CBTServer"
	serviceDisplayName = "CBT Server (Windows Portable)"
	serviceDescription = "Go HTTP/FastCGI Proxy dan Supervisor portable untuk Sistem Ujian CBT."
)

// BuildVersion can be overridden via -ldflags "-X main.BuildVersion=..."
var BuildVersion = "dev"

func main() {
	if len(os.Args) > 1 {
		switch os.Args[1] {
		case "service":
			if err := runServiceCmd(os.Args[2:]); err != nil {
				fmt.Fprintf(os.Stderr, "Error: %v\n", err)
				os.Exit(1)
			}
			return
		case "backup":
			if err := runBackupCmd(os.Args[2:]); err != nil {
				fmt.Fprintf(os.Stderr, "Error: %v\n", err)
				os.Exit(1)
			}
			return
		case "version", "--version", "-v":
			fmt.Printf("cbt-server %s\n", BuildVersion)
			return
		case "run":
			if err := runServerCmd(os.Args[2:]); err != nil {
				fmt.Fprintf(os.Stderr, "Error: %v\n", err)
				os.Exit(1)
			}
			return
		case "help", "-h", "--help":
			printUsage()
			return
		}
	}

	if err := runServerCmd(os.Args[1:]); err != nil {
		fmt.Fprintf(os.Stderr, "Error: %v\n", err)
		os.Exit(1)
	}
}

func printUsage() {
	fmt.Printf(`CBT Windows Portable Launcher (%s)

Penggunaan:
  cbt-server.exe [opsi]                 Jalankan Control Panel lokal & layanan CBT
  cbt-server.exe run [opsi]             Jalankan server secara eksplisit
  cbt-server.exe service install        Pasang sebagai Windows Service (auto-start)
  cbt-server.exe service start          Jalankan Windows Service
  cbt-server.exe service stop           Hentikan Windows Service
  cbt-server.exe service uninstall      Hapus Windows Service
  cbt-server.exe backup [--root <dir>]  Cadangkan database MariaDB ke data/backups/
  cbt-server.exe version                Tampilkan versi binary

Opsi 'run':
  --root <dir>         Direktori akar instalasi (default: folder cbt-server.exe)
  --admin-port <port>  Port Control Panel localhost (default: 9999)
  --no-browser         Jangan buka browser otomatis saat start
  --service            Mode Windows Service Control Manager (SCM)
`, BuildVersion)
}

func defaultRootDir() string {
	exe, err := os.Executable()
	if err != nil {
		wd, _ := os.Getwd()
		return wd
	}
	resolved, err := filepath.EvalSymlinks(exe)
	if err == nil {
		exe = resolved
	}
	return filepath.Dir(exe)
}

func runServerCmd(args []string) error {
	fs := flag.NewFlagSet("run", flag.ContinueOnError)
	rootDir := fs.String("root", defaultRootDir(), "Direktori akar portable CBT")
	adminPort := fs.Int("admin-port", config.DefaultAdminPort, "Port Web Control Panel (bind 127.0.0.1)")
	noBrowser := fs.Bool("no-browser", false, "Jangan buka browser otomatis")
	asService := fs.Bool("service", false, "Jalankan di bawah Windows Service Control Manager")
	if err := fs.Parse(args); err != nil {
		return err
	}

	runFn := func(ctx context.Context) error {
		mgr, err := supervisor.NewManager(*rootDir, *adminPort)
		if err != nil {
			return err
		}
		defer mgr.Close()

		panel, err := adminui.New(*adminPort, mgr)
		if err != nil {
			return err
		}

		panelErrCh := make(chan error, 1)
		go func() {
			mgr.Logs().Logf("[adminui] Control Panel aktif khusus localhost di %s", panel.URL())
			panelErrCh <- panel.Start(ctx)
		}()

		if mgr.IsConfigured() {
			mgr.Logs().Logf("[launcher] data/.env terdeteksi (INSTALLER_LOCKED=true), menyalakan layanan CBT...")
			if err := mgr.StartAll(ctx); err != nil {
				mgr.Logs().Logf("[launcher] gagal menyalakan layanan otomatis: %v (cek Control Panel di %s)", err, panel.URL())
			}
		} else {
			mgr.Logs().Logf("[launcher] instalasi belum dikonfigurasi; buka %s untuk Setup Wizard", panel.URL())
		}

		if !*noBrowser && !*asService {
			go func() {
				time.Sleep(400 * time.Millisecond)
				_ = winos.OpenBrowser(panel.URL())
			}()
		}

		select {
		case <-ctx.Done():
			mgr.Logs().Logf("[launcher] menerima sinyal berhenti, menutup layanan...")
			return nil
		case err := <-panelErrCh:
			return err
		}
	}

	if *asService {
		return winos.RunAsService(serviceName, runFn)
	}

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	return runFn(ctx)
}

func runServiceCmd(args []string) error {
	if len(args) == 0 {
		return fmt.Errorf("subcommand service wajib diisi: install | start | stop | uninstall")
	}
	sub := args[0]
	fs := flag.NewFlagSet("service", flag.ContinueOnError)
	rootDir := fs.String("root", defaultRootDir(), "Direktori akar portable CBT")
	adminPort := fs.Int("admin-port", config.DefaultAdminPort, "Port Control Panel localhost")
	if err := fs.Parse(args[1:]); err != nil {
		return err
	}

	switch sub {
	case "install":
		exe, err := os.Executable()
		if err != nil {
			return err
		}
		absRoot, err := filepath.Abs(*rootDir)
		if err != nil {
			return err
		}
		svcArgs := []string{
			"run",
			"--service",
			"--no-browser",
			"--root", absRoot,
			"--admin-port", fmt.Sprintf("%d", *adminPort),
		}
		if err := winos.InstallService(serviceName, serviceDisplayName, serviceDescription, exe, svcArgs); err != nil {
			return err
		}
		fmt.Printf("Service '%s' berhasil dipasang.\n", serviceName)
		return nil
	case "start":
		if err := winos.StartService(serviceName); err != nil {
			return err
		}
		fmt.Printf("Service '%s' dijalankan.\n", serviceName)
		return nil
	case "stop":
		if err := winos.StopService(serviceName); err != nil {
			return err
		}
		fmt.Printf("Service '%s' dihentikan.\n", serviceName)
		return nil
	case "uninstall":
		if err := winos.UninstallService(serviceName); err != nil {
			return err
		}
		fmt.Printf("Service '%s' berhasil dihapus.\n", serviceName)
		return nil
	default:
		return fmt.Errorf("subcommand service tidak dikenal: %q (gunakan install|start|stop|uninstall)", sub)
	}
}

func runBackupCmd(args []string) error {
	fs := flag.NewFlagSet("backup", flag.ContinueOnError)
	rootDir := fs.String("root", defaultRootDir(), "Direktori akar portable CBT")
	if err := fs.Parse(args); err != nil {
		return err
	}

	mgr, err := supervisor.NewManager(*rootDir, config.DefaultAdminPort)
	if err != nil {
		return err
	}
	defer mgr.Close()

	outPath, err := mgr.BackupDatabase(context.Background())
	if err != nil {
		return err
	}
	fmt.Printf("Backup tersimpan: %s\n", outPath)
	return nil
}
