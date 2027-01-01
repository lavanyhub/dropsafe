"""Runs the real Sheets script against the real database, with a fake spreadsheet in place of Google."""
import os, subprocess, sys, types
rows = []
class Sheet:
    def col_values(self, n): return [r[n-1] for r in rows]
    def append_row(self, r): rows.append(r)
    def append_rows(self, r, **k): rows.extend(r)
    sheet1 = property(lambda s: s)
sys.modules['gspread'] = types.SimpleNamespace(service_account=lambda f: types.SimpleNamespace(open_by_key=lambda k: Sheet()))
os.environ.update(GOOGLE_CREDS='x', SHEET_ID='x', DB_USER='app', DB_PASS='app'); sys.path.insert(0, 'scripts')
import sheets_sync, search_console
sheets_sync.main(); first = len(rows); sheets_sync.main()
assert first > 1 and len(rows) == first, 'A second run must add nothing'; assert len(set(r[0] for r in rows)) == len(rows)
page = lambda u, c: dict(keys=[u], clicks=c)
assert search_console.changes([page('a', 5), page('b', 90), page('c', 1)], [page('a', 50), page('b', 100), page('c', 3)]) == [('a', 50, 5)]
print('sheets and search console logic ok,', first-1, 'orders')
