"""Single-branch check using Safari's native WebDriver. Only local synthetic data."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Thread
from time import monotonic, sleep
from urllib.request import urlopen, Request
from urllib.error import HTTPError, URLError
import json

origin = 'http://127.0.0.1:4181'
feed = '''<section id="feed" class="stories-stream" data-feed-page="2">
<div style="height:150vh"></div><article id="post-video-15" class="story-video">
<a href="/watch/15" style="display:block;height:280px">Watch</a>
</article><div style="height:170vh"></div></section>'''
player = '<a data-watch-back href="/watch">Return</a>'
class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        path = self.path.split('?')[0]
        if path in ('/stories', '/watch/15'):
            html = '<!doctype html><html data-basket-preview><body>' + (feed if path=='/stories' else player)
            html += '<script type="module">import {mountWatchReturn} from "/marketplace-watch-return.js";mountWatchReturn();</script></body></html>'
            body, mime = html.encode(), 'text/html'
        elif path in ('/marketplace-watch-return.js','/marketplace-story-anchor.js','/marketplace-product-return.js'):
            body, mime = (Path('resources/js') / path[1:]).read_bytes(), 'application/javascript'
        else:
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header('Content-Type', mime)
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

server = ThreadingHTTPServer(('127.0.0.1',4181), Handler)
Thread(target=server.serve_forever,daemon=True).start()
def wd(route, body=None, method=None):
    req = Request('http://127.0.0.1:4444/'+route, method=method, data=None if body is None else json.dumps(body).encode(), headers={'Content-Type':'application/json'})
    try:
        with urlopen(req, timeout=35) as r:
            return json.load(r)['value']
    except HTTPError as err:
        raise RuntimeError(err.read().decode()) from err
def wait(test):
    limit = monotonic()+15
    while monotonic()<limit:
        try:
            result=test()
            if result: return result
        except URLError: pass
        sleep(.1)
    raise AssertionError('Safari condition not satisfied')
wait(lambda: wd('status'))
wait(lambda: urlopen('http://127.0.0.1:4182/fixture',timeout=1).status==200)
session=wd('session',{'capabilities':{'alwaysMatch':{'browserName':'Safari'}}})
prefix='session/'+session['sessionId']
def js(code):
    return wd(prefix+'/execute/sync',{'script':code,'args':[]})
def click(css):
    element=wd(prefix+'/element',{'using':'css selector','value':css})
    wd(prefix+'/element/'+element['element-6066-11e4-a52e-4f735466cecf']+'/click',{})
try:
    print(session['capabilities']['browserName'],session['capabilities']['browserVersion'],flush=True)
    wd(prefix+'/url',{'url':origin+'/stories?posts=2'})
    js("document.querySelector('article').scrollIntoView({block:'center'})")
    top=js("return document.querySelector('article').getBoundingClientRect().top")
    assert top>50
    click('article a')
    wait(lambda:js("return document.querySelector('[data-watch-back]')?.title==='Back to Community'"))
    click('[data-watch-back]')
    wait(lambda:js("return location.hash==='#post-video-15' && !!document.querySelector('article')"))
    assert abs(wait(lambda:js("return document.querySelector('article').getBoundingClientRect().top"))-top)<3
    pos=js("const a=document.querySelector('article');a.scrollIntoView({block:'start'});return a.getBoundingClientRect().top")
    print('Native Watch to Community before/after late fragment',top,pos,flush=True)
    assert abs(pos-top)<3
    wd(prefix+'/url',{'url':'http://127.0.0.1:4182/fixture'})
    wait(lambda:js('return window.fixture?.charts.size===6'))
    pt=js("""const canvas=document.getElementById('vf-income-chart');
    const arc=Chart.getChart(canvas).getDatasetMeta(0).data[0], angle=(arc.startAngle+arc.endAngle)/2;
    const r=(arc.innerRadius+arc.outerRadius)/2, b=canvas.getBoundingClientRect();
    return {x:Math.round(b.left+arc.x+Math.cos(angle)*r), y:Math.round(b.top+arc.y+Math.sin(angle)*r)};""")
    wd(prefix+'/actions',{'actions':[{'type':'pointer','id':'mouse','parameters':{'pointerType':'mouse'},'actions':[
        {'type':'pointerMove','duration':100,'origin':'viewport',**pt},{'type':'pointerDown','button':0},{'type':'pointerUp','button':0}]}]})
    message=wait(lambda:js("return document.querySelector('dialog[open]')?.innerText"))
    assert '$120.00' in message and '80% of the visible slices' in message
    assert js("return !document.querySelector('dialog img') && window.fixture.calls.length===0")
    print('Native chart selection and correct visible share passed')
finally:
    wd(prefix,method='DELETE')
    server.shutdown()
