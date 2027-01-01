"""Push confirmed orders to a Google Sheet for the growth and finance teams. Safe to re-run: it only appends new order ids.
Needs: pip install gspread pymysql, a service-account JSON, and SHEET_ID. Cron: 0 * * * *"""
import os
import gspread
import pymysql

COLUMNS = ['public_id', 'confirmed_at', 'status', 'payment_method', 'total', 'utm_source', 'utm_medium', 'utm_campaign']

def main():
    sheet = gspread.service_account(os.environ['GOOGLE_CREDS']).open_by_key(os.environ['SHEET_ID']).sheet1
    known = set(sheet.col_values(1))
    if not known:
        sheet.append_row(COLUMNS)
    db = pymysql.connect(host=os.getenv('DB_HOST', '127.0.0.1'), user=os.environ['DB_USER'], password=os.environ['DB_PASS'], database='dropsafe')
    with db.cursor() as cursor:
        cursor.execute(f"SELECT {', '.join(COLUMNS)} FROM orders WHERE confirmed_at IS NOT NULL ORDER BY id")
        rows = [[str(v or '') if i != 4 else v / 100 for i, v in enumerate(r)] for r in cursor if r[0] not in known]
    if rows:
        sheet.append_rows(rows, value_input_option='RAW')
    print(f'{len(rows)} new orders added')

if __name__ == '__main__':
    main()
