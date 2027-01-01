"""Browser test of Community Plus and Like & Bravo: pages, toolbar dialogs, errors.

Logs in as a webmaster in a headless Chrome, opens the pages of both plugins
on desktop and phone width, opens and closes every dialog of the toolbar and
records JavaScript errors, PHP messages in the page and a screenshot of each
state. Saves nothing: actions that change data at once ("Remove", "Delete")
are left out.

    PIWIGO_ADMIN_PASSWORD=... python3 -I browser.py --url http://localhost:8081 --label v17

Needs Chrome with remote debugging (see README.md) and the package
websocket-client. Writes browser-<label>.json and shots-<label>/ into the
current directory; compare two runs with compare.sh.
"""
import argparse
import base64
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from cdp import CDP
from pw import PW

parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
parser.add_argument('--url', required=True, help='address of the gallery, e.g. http://localhost:8081')
parser.add_argument('--label', default='run', help='name of this run, for the result file and the screenshots')
parser.add_argument('--album', type=int, default=0, help='album with photos to use (default: the first one with photos)')
parser.add_argument('--admin', default='admin', help='user name of a webmaster')
parser.add_argument('--cdp-port', type=int, default=9334, help='remote debugging port of Chrome')
args = parser.parse_args()
password = os.environ.get('PIWIGO_ADMIN_PASSWORD')
if not password:
    sys.exit('PIWIGO_ADMIN_PASSWORD is not set')
BASE = args.url.rstrip('/')
SHOTS = 'shots-' + args.label
os.makedirs(SHOTS, exist_ok=True)

api = PW(BASE)
if not api.login(args.admin, password):
    sys.exit('admin login failed')
album = args.album
if not album:
    albums = api.ws('pwg.categories.getList', recursive='true')['result']['categories']
    album = next(int(a['id']) for a in albums if int(a.get('nb_images') or 0) > 0)
picture = api.ws('pwg.categories.getImages', cat_id=album, per_page=1)['result']['images'][0]['id']
print('Piwigo %s, album %d, photo %s' % (api.ws('pwg.getVersion')['result'], album, picture))

c = CDP(args.cdp_port)
errors = []


def on_exception(p):
    d = p['exceptionDetails']
    errors.append({'kind': 'exception', 'text': (d.get('exception', {}).get('description') or d.get('text', ''))[:300], 'url': d.get('url', '')})


def on_console(p):
    if p['type'] in ('error', 'assert'):
        errors.append({'kind': 'console', 'text': ' '.join(str(a.get('value', a.get('description', ''))) for a in p['args'])[:300]})


def on_log(p):
    if p['entry']['level'] == 'error':
        errors.append({'kind': 'log', 'text': p['entry'].get('text', '')[:300], 'url': p['entry'].get('url', '')})


c.handlers['Runtime.exceptionThrown'] = on_exception
c.handlers['Runtime.consoleAPICalled'] = on_console
c.handlers['Log.entryAdded'] = on_log
for domain in ('Page', 'Runtime', 'Log'):
    c.send(domain + '.enable')
c.send('Page.setInterceptFileChooserDialog', enabled=True)  # "Upload" opens the file selection

PAGE_INFO = """JSON.stringify({title: document.title,
  php: /(Fatal error|Warning|Notice|Deprecated)<\\/b>:/.test(document.body.innerHTML),
  buttons: Array.from(document.querySelectorAll('[id^=communityPlus][id$=Button]')).map(function (b) { return b.id; })})"""
VISIBLE = """(function () {
  return Array.from(document.querySelectorAll('[role=dialog], .community-plus-dlg, .community-plus-pop, .community-plus-info, .community-plus-upload'))
    .filter(function (e) { var b = e.getBoundingClientRect(); return b.width > 0 && b.height > 0; })
    .map(function (e) { return (e.className || e.getAttribute('role') || e.tagName).toString().slice(0, 60) + ': ' + e.innerText.replace(/\\s+/g, ' ').slice(0, 80); });
})()"""
report = []


def shot(name):
    s = c.send('Page.captureScreenshot', format='png')
    open(os.path.join(SHOTS, name + '.png'), 'wb').write(base64.b64decode(s['data']))


def escape():
    for kind in ('keyDown', 'keyUp'):
        c.send('Input.dispatchKeyEvent', type=kind, key='Escape', code='Escape', windowsVirtualKeyCode=27)


def page(name, url, actions=(), width=1280, height=900, mobile=False):
    c.send('Emulation.setDeviceMetricsOverride', width=width, height=height, deviceScaleFactor=1, mobile=mobile)
    del errors[:]
    c.go(BASE + '/' + url, 4)
    info = json.loads(c.js(PAGE_INFO))
    shot(name)
    done = []
    for label, js in actions:
        try:
            result = c.js(js)
        except Exception as e:
            result = 'js error: %s' % str(e)[:200]
        c.pump(2)
        visible = c.js(VISIBLE)
        shot(name + '-' + label)
        done.append({'action': label, 'result': result, 'visible': visible})
        escape()
        c.pump(0.8)
    report.append({'page': name, 'url': url, 'info': info, 'actions': done, 'errors': list(errors)})
    print('%-22s buttons=%d php=%s errors=%d %s' % (name, len(info['buttons']), info['php'], len(errors), '; '.join(e['text'][:90] for e in errors)))


def click(button):
    return (button.replace('communityPlus', '').replace('Button', ''),
            "(function () { var b = document.getElementById('%s'); if (!b) return 'missing'; b.click(); return 'clicked'; })()" % button)


MENU = ('menu', "(function () { var t = document.querySelector('.navbar-toggler, [data-toggle=collapse], [data-bs-toggle=collapse]'); if (!t) return 'no toggler'; t.click(); return 'clicked'; })()")
ALBUM_BUTTONS = ['communityPlusSelectButton', 'communityPlusUploadButton', 'communityPlusNewAlbumButton',
                 'communityPlusRightsButton', 'communityPlusShareButton', 'communityPlusEditAlbumButton']
PICTURE_BUTTONS = ['communityPlusEditButton', 'communityPlusShareButton', 'communityPlusAddButton', 'communityPlusMoveButton']

# log in inside the browser
c.go(BASE + '/index.php', 3)
c.js("fetch('ws.php?format=json&method=pwg.session.login',{method:'POST',credentials:'same-origin',"
     "body:new URLSearchParams({username:%s,password:%s})}).then(r=>r.json()).then(j=>j.stat)" % (json.dumps(args.admin), json.dumps(password)))

page('home', 'index.php')
page('album', 'index.php?/category/%d' % album, [click(b) for b in ALBUM_BUTTONS])
page('picture', 'picture.php?/%s/category/%d' % (picture, album), [click(b) for b in PICTURE_BUTTONS])
page('my_photos', 'index.php?/my_photos', [click('communityPlusSelectButton')])
page('deleted_photos', 'index.php?/deleted_photos')
page('all_photos', 'index.php?/all_photos')
page('profile', 'profile.php')
page('admin-community_plus', 'admin.php?page=plugin-community_plus')
page('admin-like_bravo', 'admin.php?page=plugin-like_bravo')
page('admin-plugins', 'admin.php?page=plugins')
page('album-phone', 'index.php?/category/%d' % album, [MENU], width=390, height=844, mobile=True)
page('picture-phone', 'picture.php?/%s/category/%d' % (picture, album), width=390, height=844, mobile=True)

c.js("fetch('ws.php?format=json&method=pwg.session.logout',{credentials:'same-origin'})")
out = 'browser-%s.json' % args.label
json.dump(report, open(out, 'w'), ensure_ascii=False, indent=1)
with_errors = sum(1 for r in report if r['errors'])
with_php = sum(1 for r in report if r['info']['php'])
print('\n%d pages, with JavaScript errors: %d, with PHP messages: %d -> %s, %s/' % (len(report), with_errors, with_php, out, SHOTS))
sys.exit(1 if with_errors or with_php else 0)
