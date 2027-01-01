"""Regression flow of Community Plus against a running Piwigo. ONLY FOR A TEST GALLERY.

Creates a test member, a test album and photos, calls every web service
method of Community Plus as the member or an admin, loads the pages of the
plugin and removes everything again, also if the run aborts.

    PIWIGO_ADMIN_PASSWORD=... python3 -I flow.py --url http://localhost:8081 \
        --container my-piwigo-container --label v17

The test pictures are made inside the Piwigo container with PHP Imagick
(random fractals, so they are new on every run). Writes flow-<label>.json
into the current directory. See README.md.
"""
import argparse
import json
import os
import secrets
import subprocess
import sys
import tempfile
import traceback

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from pw import PW

parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
parser.add_argument('--url', required=True, help='address of the gallery, e.g. http://localhost:8081')
parser.add_argument('--container', required=True, help='Docker container of Piwigo, for the test pictures')
parser.add_argument('--label', default='run', help='name of this run, used for the result file')
parser.add_argument('--admin', default='admin', help='user name of a webmaster')
args = parser.parse_args()
password = os.environ.get('PIWIGO_ADMIN_PASSWORD')
if not password:
    sys.exit('PIWIGO_ADMIN_PASSWORD is not set')

results = []


def rec(name, ok, detail='', status=None):
    status = status or ('PASS' if ok else 'FAIL')
    results.append({'step': name, 'status': status, 'detail': detail if isinstance(detail, str) else json.dumps(detail, ensure_ascii=False)[:600]})
    print('%s %s%s' % (status, name, '' if status != 'FAIL' else '   ' + results[-1]['detail']))


def short(j):
    j = dict(j)
    j.pop('_http', None)
    return json.dumps(j, ensure_ascii=False)[:500]


def call(name, client, method, expect_ok=True, **kw):
    j = client.ws(method, **kw)
    rec(name, (j.get('stat') == 'ok') == expect_ok, short(j))
    return j


def post(client, **p):
    p['pwg_token'] = client.token
    return p


def new_id(j):
    r = j.get('result') if j.get('stat') == 'ok' else None
    return int(r.get('id') or r.get('cat_id') or 0) if isinstance(r, dict) else 0


# --- test pictures, made in the container ----------------------------------------

def make_pictures(directory):
    php = r'''
$out = $argv[1];
$make = function ($w, $h) { $i = new Imagick(); $i->newPseudoImage($w, $h, 'plasma:fractal'); return $i; };
foreach (array('photo1' => 80, 'photo2' => 85, 'photo3' => 90) as $n => $q) {
  $i = $make(1600, 1066); $i->setImageFormat('jpeg'); $i->setImageCompressionQuality($q); $i->writeImage("$out/$n.jpg");
}
$i = $make(800, 533); $i->setImageFormat('png'); $i->writeImage("$out/shot.png");
// the prefix sets the format: without it, Imagick writes what the extension says
$i = $make(800, 533); $i->writeImage("png:$out/png-as.jpg");
if (in_array('WEBP', Imagick::queryFormats())) { $i = $make(800, 533); $i->writeImage("webp:$out/webp-as.jpg"); }
file_put_contents("$out/fake.jpg", "this is not a picture\n");
'''
    inside = '/tmp/cp-regression-' + secrets.token_hex(4)
    subprocess.run(['docker', 'exec', args.container, 'sh', '-c',
                    'mkdir -p %s && P=$(command -v php84 || command -v php) && "$P" -r "$0" %s' % (inside, inside), php], check=True)
    subprocess.run(['docker', 'cp', '-q', '%s:%s/.' % (args.container, inside), directory], check=True)
    subprocess.run(['docker', 'exec', args.container, 'rm', '-rf', inside], check=True)


workdir = tempfile.mkdtemp(prefix='cp-regression-')
make_pictures(workdir)


def upload(client, cat, fname, chunk_size=None, send_as=None):
    data = open(os.path.join(workdir, fname), 'rb').read()
    name = send_as or fname
    size = chunk_size or len(data)
    chunks = max(1, -(-len(data) // size))
    upload_id = secrets.token_hex(8)
    last = None
    for i in range(chunks):
        last = client.ws('communityPlus.images.upload', post=post(client, cat_id=cat, name=name, upload_id=upload_id, chunk=i, chunks=chunks),
                         files={'file': (name, data[i * size:(i + 1) * size], 'application/octet-stream')})
        if last.get('stat') != 'ok':
            break
    # every photo the run made is removed at the end, also an unexpected one
    image_id = (last.get('result') or {}).get('image_id') if isinstance(last.get('result'), dict) else None
    if image_id and int(image_id) not in made:
        made.append(int(image_id))
    return last


# --- run -----------------------------------------------------------------------------

admin = PW(args.url)
member = PW(args.url)
uid = top = sub = 0
uname = ''
ids = []
made = []  # all photos uploaded by the run, for the clean-up
tags = []


def cleanup():
    """removes everything the run created, also after an abort"""
    if top and member.token:
        member.ws('communityPlus.album.delete', post=post(member, cat_id=top, confirm='true'))
    left = [i for i in set(ids + made) if admin.ws('pwg.images.getInfo', image_id=i).get('stat') == 'ok']
    if left:
        admin.ws('pwg.images.delete', post=post(admin, image_id=','.join(map(str, left))))
    albums = admin.ws('pwg.categories.getList', recursive='true').get('result', {}).get('categories', [])
    for c in albums:
        # test albums, and the home album Community Plus made for the member
        if int(c['id']) in (sub, top) or (uname and c['name'] == uname):
            admin.ws('pwg.categories.delete', post=post(admin, category_id=c['id'], photo_deletion_mode='delete_orphans'))
    for t in tags:
        admin.ws('pwg.tags.delete', post=post(admin, tag_id=t))
    if uid:
        admin.ws('pwg.users.delete', post=post(admin, user_id=uid))
    left = [i for i in set(ids + made) if admin.ws('pwg.images.getInfo', image_id=i).get('stat') == 'ok']
    rec('clean up: no test photo left', not left, str(left))
    rec('clean up: test member deleted', not uid or not admin.ws('pwg.users.getList', user_id=uid)['result']['users'])


if not admin.login(args.admin, password):
    sys.exit('admin login failed')
version = admin.ws('pwg.getVersion')['result']
major = int(str(version).split('.')[0])
print('Piwigo %s at %s' % (version, args.url))

try:
    # test member
    uname = 'cptest_' + secrets.token_hex(3)
    upw = secrets.token_urlsafe(12)
    j = call('create test member', admin, 'pwg.users.add', post=post(admin, username=uname, password=upw, email=uname + '@example.invalid'))
    uid = int(j['result']['users'][0]['id']) if j.get('stat') == 'ok' else 0
    rec('member login', member.login(uname, upw))

    # test album with the member as owner
    j = call('admin: new top-level album', admin, 'communityPlus.albums.create', post=post(admin, parent_id=0, name='CP Test ' + args.label))
    top = new_id(j)
    rec('album id returned', top > 0, short(j))
    call('admin: member may see the album', admin, 'pwg.permissions.add', post=post(admin, cat_id=top, user_id=uid, recursive='true'))
    call('admin: make member owner', admin, 'communityPlus.rights.set', post=post(admin, cat_id=top, subject='u:%d' % uid, role=4))
    j = call('admin: rights.get', admin, 'communityPlus.rights.get', cat_id=top)
    rec('member listed as owner', any(e.get('subject') == 'u:%d' % uid and e.get('role') == 4 for e in j.get('result', {}).get('direct', [])), short(j))

    # reading
    for m in ('communityPlus.album.get', 'communityPlus.album.info', 'communityPlus.album.photos', 'communityPlus.album.covers',
              'communityPlus.rights.get', 'communityPlus.album.permalink.check'):
        call('member: ' + m, member, m, cat_id=top)
    call('member: albums.targets', member, 'communityPlus.albums.targets')
    call('member: members.list', member, 'communityPlus.members.list')

    # sub-album
    sub = new_id(call('member: new sub-album', member, 'communityPlus.albums.create', post=post(member, parent_id=top, name='Sub-album "Test"')))

    # upload
    for f, chunk in (('photo1.jpg', None), ('photo2.jpg', 100000), ('shot.png', None)):
        j = upload(member, top, f, chunk)
        image_id = j.get('result', {}).get('image_id') if j.get('stat') == 'ok' else None
        rec('member: upload %s%s' % (f, ' in chunks' if chunk else ''), bool(image_id), short(j))
        if image_id:
            ids.append(int(image_id))
    j = upload(member, top, 'photo1.jpg')
    rec('member: same file again is skipped', j.get('result', {}).get('status') == 'skipped', short(j))
    j = upload(member, top, 'fake.jpg')
    rec('member: text file named .jpg is skipped', j.get('result', {}).get('reason') == 'invalid', short(j))
    for f in ('png-as.jpg', 'webp-as.jpg'):
        if os.path.exists(os.path.join(workdir, f)):
            j = upload(member, top, f)
            rec('member: %s is skipped (extension does not match)' % f, j.get('result', {}).get('reason') == 'mismatch', short(j))
    j = upload(member, top, 'photo3.jpg', send_as='IMG_0001.JPG')
    rec('member: upper case extension .JPG', j.get('result', {}).get('status') == 'uploaded', short(j))
    if j.get('result', {}).get('image_id'):
        ids.append(int(j['result']['image_id']))
    p1 = ids[0] if ids else 0

    # photo
    call('member: photo.get', member, 'communityPlus.photo.get', image_id=p1, cat_id=top)
    tag = admin.ws('pwg.tags.add', post=post(admin, name='cptest-' + secrets.token_hex(3)))['result']['id']
    tags.append(tag)
    call('member: photo.update', member, 'communityPlus.photo.update',
         post=post(member, image_id=p1, cat_id=top, name='Title "quoted"', comment='Description <b>bold</b> <a href="x">gone</a>',
                   author='Bob Tester', tags='true', **{'tag_ids[]': [tag]}))
    j = member.ws('communityPlus.photo.get', image_id=p1, cat_id=top)
    r = json.dumps(j.get('result', {}), ensure_ascii=False)
    rec('photo: title saved', 'Title' in r, r[:300])
    rec('photo: link tag removed from description', '<a' not in r and 'gone' in r and '<b>bold</b>' in r, r[:300])
    rec('photo: author saved', 'Bob Tester' in r, r[:300])
    rec('photo: tag set', str(tag) in json.dumps(j.get('result', {}).get('tags')), r[:300])
    if major >= 17:
        j = member.ws('communityPlus.photo.update', post=post(member, image_id=p1, cat_id=top, name='Title 📷', comment='Description 🌅'))
        j2 = member.ws('communityPlus.photo.get', image_id=p1, cat_id=top)
        rec('emoji in title and description', j.get('stat') == 'ok' and '📷' in json.dumps(j2.get('result', {}), ensure_ascii=False), short(j))
        j = member.ws('communityPlus.albums.create', post=post(member, parent_id=top, name='Album 🎞'))
        rec('emoji in album name', j.get('stat') == 'ok', short(j))
        if new_id(j):
            member.ws('communityPlus.album.delete', post=post(member, cat_id=new_id(j), confirm='true'))
    else:
        rec('emoji (needs the utf8mb4 tables of Piwigo 17)', True, status='SKIP')
    code, html = member.raw('picture.php?/%d/category/%d' % (p1, top))
    rec('photo page loads', code == 200 and 'Title' in html, 'HTTP %d' % code)

    # album
    call('member: album.update', member, 'communityPlus.album.update',
         post=post(member, cat_id=top, name='CP Test ' + args.label + ' new', comment='Album description', order='manual'))
    call('member: ranks.set', member, 'communityPlus.album.ranks.set', post=post(member, cat_id=top, **{'image_ids[]': list(reversed(ids))}))
    call('member: cover.set', member, 'communityPlus.album.cover.set', post=post(member, cat_id=top, image_id=ids[-1] if ids else 0))
    permalink = 'cp-test-' + secrets.token_hex(3)
    call('member: permalink.check', member, 'communityPlus.album.permalink.check', cat_id=top, permalink=permalink)
    call('member: permalink.set', member, 'communityPlus.album.permalink.set', post=post(member, cat_id=top, permalink=permalink))
    code, html = member.raw('index.php?/category/' + permalink)
    rec('album page by permalink', code == 200 and 'CP Test' in html, 'HTTP %d' % code)

    # copy, remove, move
    if len(ids) >= 2 and sub:
        call('member: images.add (copy to sub-album)', member, 'communityPlus.images.add', post=post(member, cat_id=sub, from_cat_id=top, **{'image_ids[]': [ids[1]]}))
        call('member: images.remove (from sub-album)', member, 'communityPlus.images.remove', post=post(member, cat_id=sub, **{'image_ids[]': [ids[1]]}))
        call('member: images.move (to sub-album)', member, 'communityPlus.images.move', post=post(member, cat_id=top, to_cat_id=sub, **{'image_ids[]': [ids[1]]}))
        j = member.ws('communityPlus.album.photos', cat_id=sub)
        rec('moved photo is in the sub-album', str(ids[1]) in json.dumps(j.get('result')), short(j))

    # delete, trash, undo
    if len(ids) >= 3:
        one = {'image_ids[]': [ids[2]]}
        j = call('member: images.delete (to the trash)', member, 'communityPlus.images.delete', post=post(member, **one))
        undo = j.get('result', {}).get('undo_id') if isinstance(j.get('result'), dict) else None
        if undo:
            call('member: undo the deletion', member, 'communityPlus.undo', post=post(member, undo_id=undo))
        call('member: images.delete again', member, 'communityPlus.images.delete', post=post(member, **one))
        code, html = member.raw('index.php?/deleted_photos')
        rec('page "Deleted photos" loads', code == 200, 'HTTP %d' % code)
        call('member: trash.restore', member, 'communityPlus.trash.restore', post=post(member, **one))
        call('member: images.delete a third time', member, 'communityPlus.images.delete', post=post(member, **one))
        call('member: trash.purge preview', member, 'communityPlus.trash.purge', post=post(member, preview='true', **one))
        call('member: trash.purge', member, 'communityPlus.trash.purge', post=post(member, **one))
        rec('purged photo is gone', admin.ws('pwg.images.getInfo', image_id=ids[2]).get('stat') != 'ok')

    # move a sub-album
    if sub:
        sub2 = new_id(call('member: second sub-album', member, 'communityPlus.albums.create', post=post(member, parent_id=top, name='Target')))
        call('member: album.move into the second sub-album', member, 'communityPlus.album.move', post=post(member, cat_id=sub, parent_id=sub2, confirm='true'))
        j = admin.ws('pwg.categories.getList', cat_id=sub2)
        rec('moved album has the new parent', any(int(c['id']) == sub for c in j.get('result', {}).get('categories', [])), short(j))

    # pages
    code, html = member.raw('index.php?/all_photos')
    rec('member: page "All photos" refused (401)', code == 401, 'HTTP %d' % code)
    code, html = admin.raw('index.php?/all_photos')
    rec('admin: page "All photos"', code == 200, 'HTTP %d' % code)
    for path in ('index.php', 'index.php?/category/%d' % top, 'index.php?/my_photos', 'profile.php', 'index.php?/categories'):
        code, html = member.raw(path)
        rec('member: page %s' % path, code == 200 and 'Fatal error' not in html and 'Warning</b>:' not in html, 'HTTP %d' % code)
    for path in ('admin.php', 'admin.php?page=plugin-community_plus', 'admin.php?page=plugins', 'admin.php?page=batch_manager', 'admin.php?page=album-%d' % top):
        code, html = admin.raw(path)
        rec('admin: page %s' % path, code == 200 and 'Fatal error' not in html, 'HTTP %d' % code)

    # transfer
    if ids:
        call('admin: images.transfer to the member', admin, 'communityPlus.images.transfer', post=post(admin, user_id=uid, force='true', **{'image_ids[]': [ids[0]]}))

except Exception:
    rec('run aborted', False, traceback.format_exc()[-500:])
finally:
    cleanup()
    for f in os.listdir(workdir):
        os.unlink(os.path.join(workdir, f))
    os.rmdir(workdir)

out = 'flow-%s.json' % args.label
json.dump({'url': args.url, 'piwigo': version, 'steps': results}, open(out, 'w'), ensure_ascii=False, indent=1)
failed = sum(r['status'] == 'FAIL' for r in results)
print('\n%d steps, %d failed, %d skipped -> %s' % (len(results), failed, sum(r['status'] == 'SKIP' for r in results), out))
sys.exit(1 if failed else 0)
