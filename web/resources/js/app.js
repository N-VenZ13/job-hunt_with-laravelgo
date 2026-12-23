import './bootstrap';

// After a failed validation, go to the first problem: on phones the form may
// start far below the top of the page.
document.querySelector('[role="alert"], [aria-invalid="true"]')?.focus();
