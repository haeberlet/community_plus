"""Minimal Chrome DevTools Protocol client (needs the package websocket-client)."""
import json
import time
import urllib.request

import websocket


class CDP:
    def __init__(self, port):
        tabs = json.load(urllib.request.urlopen('http://localhost:%d/json' % port))
        page = [t for t in tabs if t['type'] == 'page'][0]
        self.ws = websocket.create_connection(page['webSocketDebuggerUrl'], timeout=60, suppress_origin=True)
        self.n = 0
        self.handlers = {}

    def send(self, method, **params):
        self.n += 1
        mine = self.n
        self.ws.send(json.dumps({'id': mine, 'method': method, 'params': params}))
        while True:
            message = json.loads(self.ws.recv())
            if message.get('id') == mine:
                if 'error' in message:
                    raise RuntimeError(message['error'])
                return message.get('result')
            self.dispatch(message)

    def dispatch(self, message):
        handler = self.handlers.get(message.get('method'))
        if handler:
            handler(message['params'])

    def pump(self, seconds):
        """Handles events for a while (page loads, dialogs opening)."""
        end = time.time() + seconds
        self.ws.settimeout(0.2)
        while time.time() < end:
            try:
                self.dispatch(json.loads(self.ws.recv()))
            except websocket.WebSocketTimeoutException:
                pass
        self.ws.settimeout(60)

    def js(self, expression):
        r = self.send('Runtime.evaluate', expression=expression, awaitPromise=True, returnByValue=True)
        if 'exceptionDetails' in r:
            raise RuntimeError(r['exceptionDetails'].get('exception', {}).get('description', r['exceptionDetails']))
        return r['result'].get('value')

    def go(self, url, wait=3):
        self.send('Page.navigate', url=url)
        self.pump(wait)
