package config

import (
	"strings"
	"testing"
	"time"
)

// env turns a map into a getenv-style lookup function.
func env(values map[string]string) func(string) string {
	return func(key string) string { return values[key] }
}

func TestLoadDefaults(t *testing.T) {
	cfg, err := Load(env(map[string]string{
		"DB_DATABASE": "jobhunt",
		"DB_USERNAME": "jobhunt",
	}))
	if err != nil {
		t.Fatalf("unexpected error: %v", err)
	}

	if cfg.DBHost != "127.0.0.1" || cfg.DBPort != "5432" || cfg.DBSSLMode != "disable" {
		t.Errorf("unexpected DB defaults: host=%q port=%q sslmode=%q", cfg.DBHost, cfg.DBPort, cfg.DBSSLMode)
	}
	if cfg.FetchInterval != time.Hour {
		t.Errorf("FetchInterval = %v, want 1h", cfg.FetchInterval)
	}
	if cfg.HTTPTimeout != 15*time.Second {
		t.Errorf("HTTPTimeout = %v, want 15s", cfg.HTTPTimeout)
	}
	if cfg.FetchConcurrency != 8 {
		t.Errorf("FetchConcurrency = %d, want 8", cfg.FetchConcurrency)
	}
}

func TestLoadFetchConcurrency(t *testing.T) {
	for raw, want := range map[string]int{"1": 1, "0": 0, "32": 32} {
		cfg, err := Load(env(map[string]string{
			"DB_DATABASE": "jobhunt", "DB_USERNAME": "jobhunt", "FETCH_CONCURRENCY": raw,
		}))
		if err != nil || cfg.FetchConcurrency != want {
			t.Errorf("FETCH_CONCURRENCY=%s: got %d, %v; want %d", raw, cfg.FetchConcurrency, err, want)
		}
	}
}

func TestLoadErrors(t *testing.T) {
	tests := []struct {
		name    string
		env     map[string]string
		wantErr []string
	}{
		{
			name:    "missing required values are all reported",
			env:     map[string]string{},
			wantErr: []string{"DB_DATABASE is required", "DB_USERNAME is required"},
		},
		{
			name: "invalid duration",
			env: map[string]string{
				"DB_DATABASE": "jobhunt", "DB_USERNAME": "jobhunt",
				"FETCH_INTERVAL": "hourly",
			},
			wantErr: []string{"FETCH_INTERVAL"},
		},
		{
			name: "non-positive duration",
			env: map[string]string{
				"DB_DATABASE": "jobhunt", "DB_USERNAME": "jobhunt",
				"HTTP_TIMEOUT": "0s",
			},
			wantErr: []string{"HTTP_TIMEOUT must be positive"},
		},
		{
			name: "concurrency that is not a number",
			env: map[string]string{
				"DB_DATABASE": "jobhunt", "DB_USERNAME": "jobhunt",
				"FETCH_CONCURRENCY": "lots",
			},
			wantErr: []string{"FETCH_CONCURRENCY"},
		},
		{
			name: "negative concurrency",
			env: map[string]string{
				"DB_DATABASE": "jobhunt", "DB_USERNAME": "jobhunt",
				"FETCH_CONCURRENCY": "-1",
			},
			wantErr: []string{"FETCH_CONCURRENCY must be 0 or more"},
		},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			_, err := Load(env(tt.env))
			if err == nil {
				t.Fatal("expected an error, got nil")
			}
			for _, want := range tt.wantErr {
				if !strings.Contains(err.Error(), want) {
					t.Errorf("error %q does not mention %q", err, want)
				}
			}
		})
	}
}

func TestDatabaseURLEscapesPassword(t *testing.T) {
	cfg := Config{
		DBHost: "127.0.0.1", DBPort: "5432", DBName: "jobhunt",
		DBUser: "jobhunt", DBPassword: "p@ss/word#1", DBSSLMode: "disable",
	}

	got := cfg.DatabaseURL()
	want := "postgres://jobhunt:p%40ss%2Fword%231@127.0.0.1:5432/jobhunt?sslmode=disable"
	if got != want {
		t.Errorf("DatabaseURL() = %q, want %q", got, want)
	}
}
