"""Weekly Search Console report: clicks, pages that lost ground, and whether each page is indexed.
pip install google-api-python-client google-auth, then add the service account as a user in Search Console.
GOOGLE_CREDS=key.json SITE=https://your-site/ python3 scripts/search_console.py"""
import datetime as dt, os, re
from urllib.request import urlopen

def changes(now, before):
    """Pages whose clicks fell by 20% or more, biggest loss first. Small pages are skipped: 3 clicks to 2 is noise."""
    old = {r['keys'][0]: r['clicks'] for r in before}
    fell = [(r['keys'][0], old[r['keys'][0]], r['clicks']) for r in now if old.get(r['keys'][0], 0) >= 10 and r['clicks'] <= .8*old[r['keys'][0]]]
    return sorted(fell, key=lambda x: x[2]-x[1])

def main():
    from google.oauth2 import service_account
    from googleapiclient.discovery import build
    site = os.environ['SITE']; creds = service_account.Credentials.from_service_account_file(os.environ['GOOGLE_CREDS'], scopes=['https://www.googleapis.com/auth/webmasters'])
    api = build('searchconsole', 'v1', credentials=creds); end = dt.date.today()-dt.timedelta(days=3)   # the newest days are still filling up
    def pages(start, stop): return api.searchanalytics().query(siteUrl=site, body=dict(startDate=str(start), endDate=str(stop), dimensions=['page'], rowLimit=1000)).execute().get('rows', [])
    week = dt.timedelta(days=7); now, before = pages(end-week+dt.timedelta(days=1), end), pages(end-2*week+dt.timedelta(days=1), end-week)
    print(f"Clicks: {sum(r['clicks'] for r in now):.0f} this week, {sum(r['clicks'] for r in before):.0f} the week before")
    for page, a, b in changes(now, before): print(f'  fell {a:.0f} to {b:.0f}: {page}')
    api.sitemaps().submit(siteUrl=site, feedpath=site.rstrip('/')+'/sitemap.xml').execute()
    for url in re.findall(r'<loc>(.*?)</loc>', urlopen(site.rstrip('/')+'/sitemap.xml').read().decode()):
        status = api.urlInspection().index().inspect(body=dict(inspectionUrl=url, siteUrl=site)).execute()['inspectionResult']['indexStatusResult']
        if status.get('verdict') != 'PASS': print('  not indexed:', url, '-', status.get('coverageState'))

if __name__ == '__main__': main()
