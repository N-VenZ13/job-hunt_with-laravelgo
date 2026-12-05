package main

import (
	"context"
	"errors"
	"io/fs"
	"log/slog"
	"os"
	"os/signal"
	"syscall"
	"time"

	"github.com/joho/godotenv"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/config"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/store"
)

func main() {
	logger := slog.New(slog.NewTextHandler(os.Stdout, nil))

	// main only handles the exit code; run returns errors so deferred
	// cleanup (like closing the pool) always gets a chance to run.
	if err := run(logger); err != nil {
		logger.Error("fetcher stopped", "error", err)
		os.Exit(1)
	}
}

func run(logger *slog.Logger) error {
	// A missing .env is fine: in production the variables come from the environment.
	if err := godotenv.Load(); err != nil && !errors.Is(err, fs.ErrNotExist) {
		return err
	}

	cfg, err := config.Load(os.Getenv)
	if err != nil {
		return err
	}

	// Cancelled on Ctrl+C or SIGTERM; everything that takes this context stops with it.
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	connectCtx, cancel := context.WithTimeout(ctx, 5*time.Second)
	defer cancel()
	pool, err := store.Connect(connectCtx, cfg.DatabaseURL())
	if err != nil {
		return err
	}
	defer pool.Close()

	var activeSources int
	if err := pool.QueryRow(ctx, "SELECT count(*) FROM sources WHERE is_active").Scan(&activeSources); err != nil {
		return err
	}

	logger.Info("connected to database",
		"database", cfg.DBName,
		"active_sources", activeSources,
		"fetch_interval", cfg.FetchInterval,
		"http_timeout", cfg.HTTPTimeout,
	)
	return nil
}
