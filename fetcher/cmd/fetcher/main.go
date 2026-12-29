package main

import (
	"context"
	"errors"
	"flag"
	"fmt"
	"io/fs"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"syscall"
	"time"

	"github.com/joho/godotenv"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/config"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/runner"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/greenhouse"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/himalayas"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/lever"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/manual"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/remotive"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/smartrecruiters"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/workable"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/store"
)

const userAgent = "jobhunt-fetcher/0.1"

func main() {
	once := flag.Bool("once", false, "fetch every due source once, then exit")
	flag.Parse()

	logger := slog.New(slog.NewTextHandler(os.Stdout, nil))

	// main only handles the exit code; run returns errors so deferred
	// cleanup (like closing the pool) always gets a chance to run.
	if err := run(logger, *once); err != nil {
		logger.Error("fetcher stopped", "error", err)
		os.Exit(1)
	}
}

func run(logger *slog.Logger, once bool) error {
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

	st := store.New(pool)
	// Listings link to tags by slug, so the table must know every slug in
	// the dictionary before the first save.
	if err := st.SyncTags(connectCtx, normalize.Tags()); err != nil {
		return err
	}
	if n, err := st.TidyLocations(connectCtx); err != nil {
		return err
	} else if n > 0 {
		logger.Info("tidied saved locations", "listings", n)
	}

	// One client shared by every adapter: it reuses connections, and the
	// timeout guarantees a dead source cannot hang a run forever.
	httpClient := &http.Client{Timeout: cfg.HTTPTimeout}

	// Keys match sources.adapter. Adding a company that uses Greenhouse is a
	// new row in the sources table; only a new kind of source needs code here.
	r := runner.New(st, logger, map[string]runner.Factory{
		"remotive": func(string) (source.Source, error) {
			return remotive.New(httpClient, remotive.DefaultBaseURL, userAgent), nil
		},
		"himalayas": func(string) (source.Source, error) {
			return himalayas.New(httpClient, himalayas.DefaultBaseURL, userAgent), nil
		},
		"greenhouse": func(board string) (source.Source, error) {
			return greenhouse.New(httpClient, greenhouse.DefaultBaseURL, userAgent, board)
		},
		"workable": func(board string) (source.Source, error) {
			return workable.New(httpClient, workable.DefaultBaseURL, userAgent, board)
		},
		"smartrecruiters": func(board string) (source.Source, error) {
			return smartrecruiters.New(httpClient, smartrecruiters.DefaultBaseURL, userAgent, board)
		},
		"lever": func(board string) (source.Source, error) {
			return lever.New(httpClient, lever.DefaultBaseURL, userAgent, board)
		},
		"manual": func(string) (source.Source, error) {
			return manual.New(st), nil
		},
	}).WithConcurrency(cfg.FetchConcurrency)

	if once {
		results, err := r.RunOnce(ctx)
		if err != nil {
			return err
		}
		failed := 0
		for _, res := range results {
			if res.Err != nil {
				failed++
			}
		}
		if failed > 0 {
			return fmt.Errorf("%d of %d sources failed", failed, len(results))
		}
		return nil
	}

	logger.Info("scheduler started", "database", cfg.DBName, "interval", cfg.FetchInterval, "concurrency", cfg.FetchConcurrency)
	r.Run(ctx, cfg.FetchInterval)
	logger.Info("shutting down")
	return nil
}
