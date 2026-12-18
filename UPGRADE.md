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

#### `Report` properties are read-only

- Affects: code that changes `$data`, `$start` or `$end` on a `ThemePlate\Process\Report`,
  report callbacks included, and subclasses of `Report` that redeclare those properties or
  set them in their own constructor.
- If not migrated:
  - Assigning or unsetting one of the properties throws `Error`, and so does changing
    `$data` in place: writing, appending or unsetting a key, taking a reference to it, or
    looping over it by reference. PHPStan reports all but the loop. In a report callback the
    `Error` is caught: `Tasks` raises an `E_USER_WARNING`, the report callbacks after it still
    run, and the cron event is unscheduled when nothing is queued (see "Report callbacks that
    throw no longer stop the `Tasks` run" below).
  - A subclass that redeclares one of the properties without `readonly`, as a property or
    as a promoted constructor parameter, stops with a fatal error when the class is
    declared.
  - A subclass constructor that sets one of the properties before or after calling
    `parent::__construct()` throws `Error`. On PHP 8.2 and 8.3, so does one that sets them
    without calling `parent::__construct()`.
- Migrate: copy what you need and change the copy:

  ```php
  // 2.x
  unset( $report->data[0] );
  $count = count( $report->data );
  // 3.0
  $data = $report->data;
  unset( $data[0] );
  $count = count( $data );
  ```

  In a subclass, drop the redeclaration and pass the final values to
  `parent::__construct()`:

  ```php
  // 2.x
  class MyReport extends Report {
  	public array $data;

  	public function __construct( array $data, int $start, int $end ) {
  		parent::__construct( $data, $start, $end );
  		$this->data = array_values( $data );
  	}
  }
  // 3.0
  class MyReport extends Report {
  	public function __construct( array $data, int $start, int $end ) {
  		parent::__construct( array_values( $data ), $start, $end );
  	}
  }
  ```

  The constructor keeps its parameter names and types, so positional and named-argument
  calls need no change.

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

#### Report callbacks that throw no longer stop the `Tasks` run

- Affects: `Tasks` report callbacks that throw, and code that expects their error to leave
  `runner()` or the request that ran it (an `init` page load, the cron request).
- If not migrated: nothing fails. Any Throwable from a report callback is caught, and
  `runner()` returns normally. `Tasks` raises an `E_USER_WARNING` instead, naming the `Tasks`
  identifier and the Throwable's class but not its message, for example
  `Tasks tpt_my_day: a report callback threw RuntimeException`. Whether the warning reaches a
  log depends on the site's PHP error settings. The report callbacks after it still run.
  After them, the cron event is unscheduled when nothing is queued, and `runner()` called
  with nothing queued and no run holding the lock removes the event.
- Migrate: where the error or its message matters, catch it inside the callback:

  ```php
  $tasks->report( function ( Report $report ): void {
  	try {
  		my_send_report( $report );
  	} catch ( Throwable $e ) {
  		my_log( $e->getMessage() );
  	}
  } );
  ```
