"""Small client for the Piwigo web service, with cookies (standard library only)."""
import json
import urllib.error
import urllib.parse
import urllib.request
import http.cookiejar
import uuid


class PW:
    def __init__(self, base):
        self.base = base.rstrip('/')
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.token = None

    def raw(self, path, data=None, headers=None):
        """GET or POST a page; returns (HTTP status, body)."""
        request = urllib.request.Request(self.base + '/' + path, data=data, headers=headers or {})
        try:
            response = self.opener.open(request, timeout=120)
            return response.status, response.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode('utf-8', 'replace')

    def ws(self, method, post=None, files=None, **get):
        """Calls a web service method. post: form fields (lists for name[]),
        files: name => (file name, bytes, content type)."""
        query = urllib.parse.urlencode(dict(format='json', method=method, **get), doseq=True)
        data, headers = None, {}
        if files:
            boundary = uuid.uuid4().hex
            parts = []
            for key, value in (post or {}).items():
                for v in (value if isinstance(value, list) else [value]):
                    parts.append(('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (boundary, key, v)).encode())
            for key, (name, content, ctype) in files.items():
                parts.append(('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: %s\r\n\r\n'
                              % (boundary, key, name, ctype)).encode() + content + b'\r\n')
            parts.append(('--%s--\r\n' % boundary).encode())
            data = b''.join(parts)
            headers['Content-Type'] = 'multipart/form-data; boundary=' + boundary
        elif post is not None:
            data = urllib.parse.urlencode(post, doseq=True).encode()
            headers['Content-Type'] = 'application/x-www-form-urlencoded'
        code, body = self.raw('ws.php?' + query, data, headers)
        try:
            result = json.loads(body)
        except ValueError:
            result = {'stat': 'nojson', 'http': code, 'body': body[:800]}
        result['_http'] = code
        return result

    def login(self, user, password):
        self.ws('pwg.session.login', post={'username': user, 'password': password})
        status = self.ws('pwg.session.getStatus').get('result', {})
        self.token = status.get('pwg_token')
        return status.get('username') == user
