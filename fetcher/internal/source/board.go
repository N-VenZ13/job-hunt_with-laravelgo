package source

import (
	"errors"
	"fmt"
	"regexp"
)

// Board names are the company slug in a careers URL ("straitsx", "ajaib").
// Checking the shape keeps a bad value in the database from building a
// strange URL in an adapter that serves many companies.
var boardPattern = regexp.MustCompile(`^[A-Za-z0-9_-]+$`)

// ValidateBoard checks the board column of a sources row for a shared adapter.
func ValidateBoard(board string) error {
	if board == "" {
		return errors.New("board is required")
	}
	if !boardPattern.MatchString(board) {
		return fmt.Errorf("invalid board %q", board)
	}
	return nil
}
