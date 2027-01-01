# Regression tests against a running Piwigo

For checking Community Plus (and the pages of Like & Bravo) after an update of
Piwigo, of a theme or of another plugin. **Only for a test gallery**, best a
copy of it: the runs create and delete a test member, albums and photos.

Run every test before and after the change and compare the results.

| Script | What it does |
|---|---|
| `flow.py` | A test member does everything the plugin offers through its web service: albums, upload (chunks, duplicates, wrong extensions), captions, tags, copy, move, remove, trash, undo, rights, permalink, pages. Cleans up afterwards. |
| `browser.py` | Opens the pages of both plugins in a headless Chrome (desktop and phone width), opens and closes every toolbar dialog, records JavaScript errors and PHP messages, takes screenshots. Changes nothing. |
| `compare.sh` | Compares the screenshots of two browser runs. |

The other tests: `php tests/run.php` (business rules, no Piwigo needed) and the
scenarios of Like & Bravo (`php tests/scenarios.php` inside the container).

## Requirements

- Python 3, a user with webmaster status, its password in the environment
  variable `PIWIGO_ADMIN_PASSWORD` (never in a file of this repository).
- `flow.py`: Piwigo in a Docker container with PHP Imagick (the test pictures
  are made there).
- `browser.py`: Chrome and the Python package `websocket-client`, e.g.

  ```sh
  python3 -m pip install --target /tmp/cp-lib websocket-client
  "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" --headless=new \
    --remote-debugging-port=9334 --user-data-dir=/tmp/cp-chrome about:blank &
  ```

## Example

```sh
cd /tmp/cp-run            # results are written to the current directory
export PIWIGO_ADMIN_PASSWORD=...
T=/path/to/community_plus/tests/regression

python3 -I $T/flow.py --url http://localhost:8081 --container my-piwigo-container --label before
PYTHONPATH=/tmp/cp-lib python3 $T/browser.py --url http://localhost:8081 --label before
# ... update Piwigo, the theme or a plugin ...
python3 -I $T/flow.py --url http://localhost:8081 --container my-piwigo-container --label after
PYTHONPATH=/tmp/cp-lib python3 $T/browser.py --url http://localhost:8081 --label after
$T/compare.sh shots-before shots-after my-piwigo-image
```

Differences in the screenshots are not always errors: album covers chosen at
random by Piwigo also change between runs.

To catch PHP messages that do not reach the page, let the test copy write them
into a file, e.g. at the end of `local/config/config.inc.php`:

```php
@ini_set('log_errors', '1');
@ini_set('error_log', PHPWG_ROOT_PATH.'_data/php-errors.log');
```
