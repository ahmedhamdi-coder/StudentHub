# StudentHub tests

Both suites run against a live PHP server and create their own random users, so they can be repeated on the same database.

1. Start the server from the folder that contains `StudentHub`:
   `php -S 127.0.0.1:8000 -t .`
2. API tests (Python 3, no packages needed):
   `python tests/api_test.py`
3. UI tests (Node 18+):
   `cd tests && npm install && node ui_test.js`

If the server root is the `StudentHub` folder itself, pass its URL: `python tests/api_test.py http://127.0.0.1:8000/` and `node ui_test.js http://127.0.0.1:8000/`.

The API suite covers authentication, login throttling, CSRF, validation, CRUD for every section and data isolation between users. The UI suite loads the real pages in jsdom and covers registration, the dashboard, search, sorting, overdue highlighting, modals, settings and logout.
