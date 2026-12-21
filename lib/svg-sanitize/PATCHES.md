# Changes to the bundled library

enshrined/svg-sanitize 1.1.1 (GPL-2.0-or-later), from https://github.com/darylldoyle/svg-sanitizer.
`src/svg-scanner.php` (command-line tool) is not bundled.

Two changes, without any change in behavior, so that WordPress Plugin Check reports no error (redo them after each update of the library):

1. `src/Sanitizer.php`: `preg_last_error()` cast to `(int)` in the three `RegexException` messages (it already returns an integer).
2. `src/ElementReference/Subject.php`: `phpcs:ignore` comment on the `NestingException` (its 4th argument is the DOM element kept on the exception, never output).
