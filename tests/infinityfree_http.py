"""Browser-independent HTTP regression for a disposable local simulated installation.

Requires isolated pgr_sim_test, a seeded catalogue, and a synthetic administrator.
Never point at a deployed or populated application.
"""
import datetime
import http.cookiejar
import os
import re
import secrets
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

BASE = os.environ.get("PGR_BASE", "http://127.0.0.1:8085").rstrip("/")
if (os.environ.get("PGR_ISOLATED") != "yes"
        or urllib.parse.urlsplit(BASE).hostname not in ("127.0.0.1", "localhost")
        or "database.default.database = pgr_sim_test" not in Path(".env").read_text()):
    raise SystemExit("Requires disposable local pgr_sim_test.")
class Inputs(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.fields = {}
        self.feed(html)
    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "input" and "name" in attrs and "value" in attrs:
            self.fields[attrs["name"]] = attrs["value"]

def client():
    return urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def request(opener, path, fields=None, csrf=None, expected=200):
    if fields is not None:
        fields = dict(fields)
        if csrf is not None:
            fields["csrf_test_name"] = Inputs(csrf).fields["csrf_test_name"]
        fields = urllib.parse.urlencode(fields, doseq=True).encode()
    try:
        response = opener.open(BASE + path, data=fields, timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        data = response.read()
        url = urllib.parse.urlsplit(response.geturl()).path
        if response.code not in (expected if isinstance(expected,tuple) else (expected,)):
            raise AssertionError((path, response.code, url, data[:300]))
        return url, data

def page(opener, path):
    return request(opener,path)[1].decode("utf-8")
def post(opener, path, fields, form):
    return request(opener,path,fields,form)
def check(condition, label):
    if not condition:
        raise AssertionError(label)
    print("PASS", label, flush=True)

hiker=client()
admin=client()
other=client()
email=secrets.token_hex(6)+"@example.invalid"
password="QA-PeakGear-"+secrets.token_hex(12)
register=page(hiker,"/register")
url,_=post(hiker,"/register",{"fullname":"QA Hiker","email":email,"phone":"0123456789","emergency":"0198765432","password":password,"confirm":password},register)
check(url=="/login","Hiker registration")
url,_=post(hiker,"/login",{"email":email,"password":password},page(hiker,"/login"))
check(url=="/","Hiker login")
check("QA Hiker" in page(hiker,"/profile"),"Hiker profile")
_,profile=post(hiker,"/profile",{"fullname":"QA Hiker Updated","email":email,"phone":"0123456789","emergency":"0198765432"},page(hiker,"/profile"))
check("QA Hiker Updated" in profile.decode(),"Hiker profile update")
check("No equipment found" in page(hiker,"/equipment?q=NoSuchEquipment"+secrets.token_hex(6)),"Catalogue text search filters results")
check("item" in page(hiker,"/equipment?category=Camping+Tents"),"Catalogue category filter")

request(hiker,"/management",expected=403)
check(True,"Hiker denied Administrator route")
url,_=post(admin,"/login",{"email":os.environ["PGR_ADMIN_EMAIL"],"password":os.environ["PGR_ADMIN_PASSWORD"]},page(admin,"/login"))
check(url=="/management","Administrator login")
# Test an actual multipart JPEG upload before referencing it in stock history.
def upload(path,fields,photo,name,form):
    token=Inputs(form).fields["csrf_test_name"]
    boundary=secrets.token_hex(16)
    lines=[]
    for key,value in {**fields,"csrf_test_name":token}.items():
        lines += [f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()]
    lines += [f'--{boundary}\r\nContent-Disposition: form-data; name="photo"; filename="{name}"\r\nContent-Type: image/jpeg\r\n\r\n'.encode(),photo,b"\r\n",f'--{boundary}--\r\n'.encode()]
    req=urllib.request.Request(BASE+path,data=b"".join(lines),headers={"Content-Type":"multipart/form-data; boundary="+boundary})
    with admin.open(req,timeout=20) as res: return urllib.parse.urlsplit(res.geturl()).path,res.read().decode()
gearname="QA photo "+secrets.token_hex(4)
fields={"name":gearname,"category":"Camping Tents","description":"QA synthetic","daily_rate":"12.30","total_stock":"2","active":"1"}
url,raw=upload("/management/equipment",fields,b"not an image","bad.jpg",page(admin,"/management/equipment/new"))
check(url=="/management/equipment/new","Invalid equipment image rejected")
url,raw=upload("/management/equipment",fields,Path("public/assets/images/equipment-01.jpg").read_bytes(),"photo.jpg",page(admin,"/management/equipment/new"))
check(url=="/management/equipment","Valid JPEG equipment creation")
listing=page(admin,"/management/equipment?q="+urllib.parse.quote(gearname))
gear_id=re.search(r"/management/equipment/(\d+)",listing).group(1)
gearform=page(admin,"/management/equipment/"+gear_id)
photo_path=re.search(r"/uploads/equipment/[a-f0-9]{32}\.jpg",gearform).group(0)
check(request(admin,photo_path)[1].startswith(b"\xff\xd8"),"Uploaded JPEG served")
edit={k:v for k,v in fields.items() if k!="total_stock"}
edit["name"]=gearname+" changed"
_,raw=post(admin,"/management/equipment/"+gear_id,edit,gearform)
check("Equipment saved" in raw.decode(),"Equipment update")
_,raw=post(admin,"/management/equipment/"+gear_id+"/delete",{},page(admin,"/management/equipment/"+gear_id))
check("Equipment removed" in raw.decode(),"Unreferenced equipment removal")

today=datetime.date.today().isoformat()
# Source PHP uses Malaysia date; use the date rendered in the actual cart if needed.
def booking():
    listing=page(hiker,"/equipment")
    ids=re.findall(r'/equipment/([0-9]+)',listing)
    assert ids, "No catalogue item"
    item=ids[0]
    detail=page(hiker,"/equipment/"+item)
    fields=Inputs(detail).fields
    pickup=fields.get("pickup",today)
    due=fields.get("due",pickup)
    post(hiker,"/cart/"+item,{"action":"add","quantity":"1","pickup":pickup,"due":due},detail)
    cart=page(hiker,"/cart")
    _,raw=post(hiker,"/checkout",{"pickup":pickup,"due":due,"selected[]":[item],"quantities["+item+"]":"1"},cart)
    review=raw.decode()
    token=Inputs(review).fields["token"]
    url,raw=post(hiker,"/checkout/confirm",{"token":token},review)
    match=re.fullmatch(r"/bookings/(\d+)/pay",url)
    assert match,(url,raw[:300])
    rental=match.group(1)
    checkout=raw.decode()
    check("Simulated payment" in checkout,"Checkout explicitly shows no real charge")
    url,raw=post(hiker,url,{"method":"card"},checkout)
    payment=re.fullmatch(r"/payments/(\d+)",url).group(1)
    check("No real funds transferred" in raw.decode(),"Simulated payment confirmation")
    check(request(hiker,f"/payments/{payment}/receipt")[1].startswith(b"%PDF-"),"Payment PDF receipt")
    return rental,payment,item

r,p,item=booking()
request(other,f"/payments/{p}")  # unauthenticated redirect to login
check(request(other,f"/payments/{p}")[0]=="/login","Unauthenticated request redirects")
_,_=post(hiker,f"/bookings/{r}/cancel",{},page(hiker,f"/bookings/{r}"))
payment_detail=page(admin,f"/management/payments/{p}")
ref=Inputs(payment_detail).fields["refund_reference"]
_,raw=post(admin,f"/management/payments/{p}/refund",{"refund_reference":ref},payment_detail)
check("Refunded" in raw.decode(),"Administrator full refund")
if BASE.startswith("https://"):
    danger=page(admin,"/management/danger-zone?scope=payments")
    _,raw=post(admin,"/management/danger-zone/preview",{"scope":"payments","mode":"selected","selected[]":[p]},danger)
    check("Payment history is protected" in raw.decode(),"Public maintenance default protects simulated payment ledger")
    check(request(admin,f"/management/payments/{p}/receipt")[1].startswith(b"%PDF-"),"Protected refund remains accessible")
r,p,item=booking()
detail=page(admin,f"/management/rentals/{r}")
_,raw=post(admin,f"/management/rentals/{r}/collect",{f"verified[{item}]":"1"},detail)
check("Collection recorded" in raw.decode(),"Administrator collection")
detail=page(admin,f"/management/rentals/{r}")
_,raw=post(admin,f"/management/rentals/{r}/return",{f"verified[{item}]":"1",f"items[{item}][damaged_qty]":"0",f"items[{item}][notes]":"QA inspection"},detail)
check("Return inspection saved" in raw.decode(),"Administrator return inspection")
for path in ["/management","/management/equipment","/management/customers","/management/calendar","/management/condition","/management/utilisation","/management/collections","/management/rentals","/management/payments","/management/danger-zone","/management/reports?type=payments&status=paid&sort=payment_high"]:
    check("<main" in page(admin,path),"Administrator route "+path)
for report in ("rentals","inventory","adjustments","payments"):
    check(request(admin,"/management/reports/pdf?type="+report)[1].startswith(b"%PDF-"),"Report PDF "+report)
    check(request(admin,"/management/reports/csv?type="+report)[1].startswith(b"\xef\xbb\xbf"),"Report CSV "+report)
check(request(admin,"/management/payments/pdf")[1].startswith(b"%PDF-"),"Transaction PDF export")
check("Payment History" in page(hiker,"/payments"),"Hiker payment history")
request(hiker,"/logout",fields={},expected=(200,403,404)) # CSRF redirect; no state change
check("Payment History" in page(hiker,"/payments"),"Missing CSRF token cannot log Hiker out")
post(hiker,"/logout",{},page(hiker,"/payments"))
check(request(hiker,"/payments")[0]=="/login","Hiker logout")
print("HTTP regression complete")
