# Upgrade guide

## From 2.x to 3.0

> Draft: this section is incomplete until v3.0.0 is tagged.

### Requirements

- PHP 8.2 or later.
- WordPress 6.5 or later.
- For maintainers only (require-dev): `themeplate/tester` `^3`.

### Breaking changes

#### `Async` takes an identifier as its first argument

- Affects: code that constructs `ThemePlate\Process\Async` directly.
- If not migrated: most calls fail with `ArgumentCountError` or `TypeError`. A call whose
  first argument is a string and whose args array is itself a callable still runs, and
  registers the wrong callback.
- Migrate:

  ```php
  // 2.x
  new Async( $callback, $args );
  // 3.0
  new Async( 'my_job', $callback, $args );
  ```

  The identifier is used exactly as given. An empty or whitespace-only identifier throws
  `InvalidArgumentException`. Give each job its own identifier, register a job under the
  same identifier in the sending and the receiving request, and never start one with
  `tpt_`, which `Tasks` reserves. A second registration under the same identifier is not
  rejected: the first registration handles the request.

### Behaviour changes

#### `get_identifier()` returns a new AJAX action name

- Affects: code that stores, hardcodes or compares the value of `Async::get_identifier()`
  or `Tasks::get_identifier()`, and sites with background jobs in flight during the upgrade.
- If not migrated: nothing fails. The AJAX action of every `Async` and `Tasks` changes, and
  the 2.x action names are no longer answered. A stored or hardcoded 2.x name matches no
  request.
- Migrate: read the action from `get_identifier()` on each request instead of storing it.
  The action is now `tpa_` followed by 64 hexadecimal characters, derived from the
  identifier alone, so it is the same in every request.

  Batches that `Tasks` saved before the upgrade keep their option names and resume: the
  scheduled cron event runs them, or, when no event is scheduled and no run holds the
  lock, the next `init` does. A standalone `Async` dispatch sent during the deploy is not
  stored anywhere and can be lost.
