// Package config reads the fetcher settings from environment variables.
package config

import (
	"errors"
	"fmt"
	"net"
	"net/url"
	"strconv"
	"time"
)

type Config struct {
	DBHost     string
	DBPort     string
	DBName     string
	DBUser     string
	DBPassword string
	DBSSLMode  string

	// How often all active sources are fetched.
	FetchInterval time.Duration
	// Upper bound for a single HTTP request to a source.
	HTTPTimeout time.Duration
	// How many sources are fetched at the same time; 0 means no limit.
	FetchConcurrency int
}

// Load builds a Config from the given lookup function. Passing os.Getenv in
// production and a map in tests keeps this function free of global state.
func Load(getenv func(string) string) (Config, error) {
	cfg := Config{
		DBHost:     withDefault(getenv("DB_HOST"), "127.0.0.1"),
		DBPort:     withDefault(getenv("DB_PORT"), "5432"),
		DBName:     getenv("DB_DATABASE"),
		DBUser:     getenv("DB_USERNAME"),
		DBPassword: getenv("DB_PASSWORD"),
		DBSSLMode:  withDefault(getenv("DB_SSLMODE"), "disable"),
	}

	// Collect every problem instead of stopping at the first one,
	// so a misconfigured .env can be fixed in one go.
	var errs []error
	if cfg.DBName == "" {
		errs = append(errs, errors.New("DB_DATABASE is required"))
	}
	if cfg.DBUser == "" {
		errs = append(errs, errors.New("DB_USERNAME is required"))
	}

	var err error
	if cfg.FetchInterval, err = parseDuration(getenv, "FETCH_INTERVAL", time.Hour); err != nil {
		errs = append(errs, err)
	}
	if cfg.HTTPTimeout, err = parseDuration(getenv, "HTTP_TIMEOUT", 15*time.Second); err != nil {
		errs = append(errs, err)
	}
	if cfg.FetchConcurrency, err = parseNonNegativeInt(getenv, "FETCH_CONCURRENCY", 8); err != nil {
		errs = append(errs, err)
	}

	if len(errs) > 0 {
		return Config{}, errors.Join(errs...)
	}
	return cfg, nil
}

// DatabaseURL returns a postgres:// connection string. net/url takes care of
// escaping, so passwords with characters like @ or / do not break the URL.
func (c Config) DatabaseURL() string {
	u := url.URL{
		Scheme:   "postgres",
		User:     url.UserPassword(c.DBUser, c.DBPassword),
		Host:     net.JoinHostPort(c.DBHost, c.DBPort),
		Path:     c.DBName,
		RawQuery: url.Values{"sslmode": {c.DBSSLMode}}.Encode(),
	}
	return u.String()
}

func withDefault(value, fallback string) string {
	if value == "" {
		return fallback
	}
	return value
}

func parseDuration(getenv func(string) string, key string, fallback time.Duration) (time.Duration, error) {
	raw := getenv(key)
	if raw == "" {
		return fallback, nil
	}
	d, err := time.ParseDuration(raw)
	if err != nil {
		return 0, fmt.Errorf("%s: %w", key, err)
	}
	if d <= 0 {
		return 0, fmt.Errorf("%s must be positive, got %s", key, raw)
	}
	return d, nil
}

func parseNonNegativeInt(getenv func(string) string, key string, fallback int) (int, error) {
	raw := getenv(key)
	if raw == "" {
		return fallback, nil
	}
	n, err := strconv.Atoi(raw)
	if err != nil {
		return 0, fmt.Errorf("%s: %q is not a whole number", key, raw)
	}
	if n < 0 {
		return 0, fmt.Errorf("%s must be 0 or more, got %d", key, n)
	}
	return n, nil
}
