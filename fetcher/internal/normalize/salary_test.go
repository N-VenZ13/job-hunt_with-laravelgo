package normalize

import "testing"

func TestParseSalary(t *testing.T) {
	tests := []struct {
		in       string
		ok       bool
		min, max int64
		currency string
		period   string
	}{
		// Formats seen in real Remotive responses.
		{"$40k - $55k", true, 40_000, 55_000, "USD", "year"},
		{"$57K - $67K", true, 57_000, 67_000, "USD", "year"},
		{"$3.5k–$5k/month", true, 3_500, 5_000, "USD", "month"},
		{"$14/hour", true, 14, 14, "USD", "hour"},
		{"$20k -$35k", true, 20_000, 35_000, "USD", "year"},

		// Separator styles.
		{"USD 60,000 - 80,000 per year", true, 60_000, 80_000, "USD", "year"},
		{"€50.000 - €60.000", true, 50_000, 60_000, "EUR", "year"},
		{"£45,000 p.a.", true, 45_000, 45_000, "GBP", "year"},
		{"S$5,000 - 7,000 monthly", true, 5_000, 7_000, "SGD", "month"},

		// Formats built by the Himalayas adapter.
		{"AUD 420.00 - 600.00 monthly", true, 420, 600, "AUD", "month"},
		{"A$90k - A$110k", true, 90_000, 110_000, "AUD", "year"},
		{"INR 3500000.00 - 7000000.00 annual", true, 3_500_000, 7_000_000, "INR", "year"},
		{"PHP 40000.00 monthly", true, 40_000, 40_000, "PHP", "month"},

		// Indonesian formats.
		{"Rp 8.000.000 - 12.000.000 / bulan", true, 8_000_000, 12_000_000, "IDR", "month"},
		{"IDR 6jt - 9jt", true, 6_000_000, 9_000_000, "IDR", ""},
		{"Rp8,5 juta per bulan", true, 8_500_000, 8_500_000, "IDR", "month"},

		// Order and missing period.
		{"$55k - $40k", true, 40_000, 55_000, "USD", "year"},
		{"$500", true, 500, 500, "USD", ""},
		{"45000-60000", true, 45_000, 60_000, "", "year"},

		// Nothing usable.
		{"", false, 0, 0, "", ""},
		{"Competitive", false, 0, 0, "", ""},
		{"Negotiable / Nego", false, 0, 0, "", ""},
	}

	for _, tt := range tests {
		t.Run(tt.in, func(t *testing.T) {
			got, ok := ParseSalary(tt.in)
			if ok != tt.ok {
				t.Fatalf("ok = %v, want %v (got %+v)", ok, tt.ok, got)
			}
			if !ok {
				if got.Min != nil || got.Max != nil {
					t.Errorf("expected no amounts, got %+v", got)
				}
				return
			}
			if *got.Min != tt.min || *got.Max != tt.max {
				t.Errorf("range = %d-%d, want %d-%d", *got.Min, *got.Max, tt.min, tt.max)
			}
			if got.Currency != tt.currency {
				t.Errorf("currency = %q, want %q", got.Currency, tt.currency)
			}
			if got.Period != tt.period {
				t.Errorf("period = %q, want %q", got.Period, tt.period)
			}
		})
	}
}
