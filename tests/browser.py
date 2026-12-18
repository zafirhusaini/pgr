from playwright.sync_api import sync_playwright
import secrets, subprocess, os
from pathlib import Path

# This script creates local fixtures, including a temporary administrator.
if os.getenv("PGR_ISOLATED") != "yes":
    raise SystemExit("Run only on an isolated pgr_test installation.")
if not __debug__:
    raise SystemExit("Assertions must be enabled.")
errors = []

base = "http://127.0.0.1:8088"


def sql(q):
    return subprocess.check_output(
        [
            "mysql",
            "--host=127.0.0.1",
            "--port=" + os.getenv("PGR_PORT", "3306"),
            "--user=" + os.environ["PGR_DB_USER"],
            "-N",
            "pgr_test",
            "-e",
            q,
        ],
        text=True,
    ).strip()


if "database.default.database = pgr_test" not in Path(".env").read_text().splitlines():
    raise SystemExit("Expected database.default.database = pgr_test in .env")


def go(path):
    r = t.goto(base + path)
    assert r.status == 200, (path, r.status)


def submit(selector="form.fields button.btn-green"):
    with t.expect_navigation():
        t.locator(selector).first.click()


def fill(**fields):
    for k, v in fields.items():
        t.locator(f'[name="{k}"]').first.fill(str(v))


def login(email):
    go("/login")
    fill(email=email, password=pw)
    submit()


def register():
    email = secrets.token_hex(5) + "@example.invalid"
    go("/register")
    fill(
        fullname="QA Hiker",
        email=email,
        password=pw,
        confirm=pw,
        phone="0123456789",
        emergency="0123456789",
    )
    submit()
    assert t.url.endswith("login"), t.locator("body").inner_text()[:300]
    return email


def create():
    global t
    t = b.new_page()
    t.set_default_timeout(4000)
    t.on("pageerror", lambda e: errors.append(str(e)))
    t.on("dialog", lambda d: d.accept())
    t.on(
        "response",
        lambda r: errors.append((r.status, r.url)) if r.status >= 400 else None,
    )


def page():
    print(t.url)


pw = secrets.token_hex(10)
with sync_playwright() as p:
    b = p.chromium.launch(executable_path=os.getenv("CHROMIUM"))
    create()
    email = register()
    login(email)
    page()
    go("/equipment/1")
    fill(quantity=2)
    submit("[data-add]")
    page()
    submit("[data-days] button")
    page()
    ref = t.url.split("/")[-2]
    path = "/bookings/" + ref

    def pdf(url):
        r = t.request.get(base + url)
        assert r.body().startswith(b"%PDF"), (r.status, url)

    pdf(path + "/pdf")
    assert t.request.get(base + "/management").status == 403
    go("/bookings")
    go("/profile")
    fill(fullname="QA Updated")
    submit()
    assert "Profile updated" in t.content()
    owner = t
    create()
    other = register()
    login(other)
    for u in [path, path + "/pdf", path + "/confirmed"]:
        assert t.request.get(base + u).status == 404
    go("/equipment/2")
    submit("[data-add]")
    submit("[data-days] button")
    cancel = t.url.split("/")[-2]
    submit("[data-confirm] button")
    assert sql("select status from rentals where id=" + cancel) == "cancelled"
    print("Ownership and cancellation passed")
    go("/password")
    fill(current=pw, password=pw + "2", confirm=pw + "2")
    submit()
    assert "Password changed" in t.content()
    t.click('[aria-label="Account menu"]')
    submit('[action="/logout"] button')
    assert t.url == base + "/"
    admin = register()
    sql("update users set role='admin' where email='" + admin + "'")
    login(admin)
    page()
    go("/management/rentals/" + ref)
    submit("[data-confirm] button")
    t.locator("input[type=number]").first.fill("1")
    submit("[data-confirm] button")
    assert sql("select status from rentals where id=" + ref) == "returned"
    print("Inspection passed")
    for typ in ["rentals", "inventory", "adjustments"]:
        go("/management/reports?type=" + typ)
        pdf("/management/reports/pdf?type=" + typ)
    print("PDFs passed")
    for url in [
        "calendar",
        "customers",
        "condition",
        "utilisation",
        "rentals?overdue=1",
        "rentals?customer=1",
        "reports?type=adjustments&action=damaged",
        "equipment",
        "equipment/new",
        "equipment/1",
    ]:
        go("/management/" + url)
    pdf("/management/utilisation/pdf")
    print("Operations passed")
    adminpage = t
    create()
    guest = t
    for who, urls in [
        (
            guest,
            [
                "/",
                "/equipment",
                "/equipment/1",
                "/how-it-works",
                "/about",
                "/faq",
                "/terms",
                "/privacy",
                "/rental-policy",
                "/contact",
                "/login",
                "/register",
            ],
        ),
        (owner, ["/dashboard", "/profile", "/password", "/bookings", path, "/cart"]),
        (
            adminpage,
            [
                "/management",
                "/management/rentals",
                "/management/calendar",
                "/management/equipment",
                "/management/equipment/1",
                "/management/customers",
                "/management/condition",
                "/management/utilisation",
                "/management/reports",
                "/management/rentals/" + ref,
            ],
        ),
    ]:
        t = who
        t.on(
            "console",
            lambda msg: errors.append(msg.text[:100]) if msg.type == "error" else None,
        )
        if t == owner:
            go("/equipment/2")
            submit("[data-add]")
        for u in urls:
            go(u)
            t.evaluate("document.fonts.ready")
            for width in (360, 390, 768, 1024, 1440):
                t.set_viewport_size({"width": width, "height": 900})
                overflow = t.evaluate(
                    "document.documentElement.scrollWidth - innerWidth"
                )
                assert not overflow, (u, width, overflow)
    print("Viewport checks completed")
    t = guest
    t.set_viewport_size({"width": 360, "height": 740})
    go("/")
    t.focus("button.menu")
    t.keyboard.press("Enter")
    t.wait_for_selector("#public-nav a:visible")
    t.locator("#public-nav a").nth(1).click()
    assert t.url.endswith("equipment")
    print("Mobile nav passed")
    import concurrent.futures as cf, urllib.request as http, urllib.parse as parse, threading

    def payload():
        return (
            t.evaluate(
                "Object.fromEntries(new FormData(document.querySelector('[data-days]')))"
            ),
            "; ".join(c["name"] + "=" + c["value"] for c in t.context.cookies()),
        )

    def race(carts):
        barrier = threading.Barrier(2)

        def post(pair):
            fields, cookies = pair
            req = http.Request(
                base + "/checkout",
                parse.urlencode(fields).encode(),
                {"Cookie": cookies, "Referer": base + "/cart"},
            )
            barrier.wait()
            with http.urlopen(req, timeout=8) as r:
                return r.url

        with cf.ThreadPoolExecutor(2) as pool:
            print(list(pool.map(post, carts)))

    def item():
        key = secrets.token_hex(5)
        return sql(
            f"insert into equipment_items(item_code,name,category,daily_rate,total_stock) values ('{key}','QA gear','Camping Tents',5.11,1); select last_insert_id()"
        )

    def booked(i):
        return sql("select count(*) from rental_items where equipment_id=" + i)

    def buy(i):
        go("/equipment/" + i)
        submit("[data-add]")
        return payload()

    i = item()
    buyers = []
    for k in range(2):
        create()
        login(register())
        buyers.append(buy(i))
    race(buyers)
    assert booked(i) == "1"
    print("Last unit race passed")
    create()
    login(register())
    i = item()
    sql("update equipment_items set total_stock=10 where id=" + i)
    payload1 = buy(i)
    race([payload1, payload1])
    assert booked(i) == "1"
    print("Duplicate race passed")
    i = item()
    buy(i)
    sql("update equipment_items set daily_rate=9.01 where id=" + i)
    submit("[data-days] button")
    assert booked(i) == "0" and "Rate changed" in t.content()
    print("Stale rate passed")
    resp = t.request.post(
        base + "/checkout", form={"token": payload()[0]["token"]}, max_redirects=0
    )
    assert resp.status in (302, 303, 403) and booked(i) == "0"
    print("CSRF rejection passed")
    go("/cart")
    t.locator("input[name=quantity]").fill("0")
    assert t.locator("[data-days] output").inner_text() == "0.00"
    submit("[data-rate] button")
    assert "empty" in t.content()
    print("Cart removal passed")
    go(
        "/equipment?category=Camping%20Tents&min=10&max=50&sort=high&pickup=2099-01-01&due=2099-01-04"
    )
    assert "3 billable" in t.content() and t.locator(".product").count() == 2
    t.locator(".product").first.click()
    assert "135.00" in t.locator("output").inner_text()
    print("Filter, dates and estimate passed")
    create()
    admin = register()
    sql("update users set role='admin' where email='" + admin + "'")
    login(admin)
    go("/management/equipment/new")
    code = secrets.token_hex(5)
    fill(name=code, description="QA gear", daily_rate="1.49", total_stock="7")
    t.locator("[name=photo]").set_input_files("public/assets/images/ridge-small.webp")
    submit("button.btn-green")
    assert "Equipment saved" in t.content(), t.locator("body").inner_text()[:300]
    i = sql("select id from equipment_items where name='" + code + "'")
    go("/management/equipment/" + i)
    fill(name=code + "edit")
    submit("button.btn-green")
    assert sql("select name from equipment_items where id=" + i) == code + "edit"
    go("/management/equipment/" + i)
    submit("[data-confirm] button")
    assert not sql("select id from equipment_items where id=" + i)
    print("CRUD with WebP passed")
    go("/management/equipment/new")
    fill(name=code, daily_rate="2.49", total_stock="1")
    t.locator("[name=photo]").set_input_files("README.md")
    submit("button.btn-green")
    assert not sql("select id from equipment_items where name='" + code + "'")
    print("Invalid upload rejected")
    for k in range(12):
        go("/login")
        fill(email=admin, password="invalid")
        submit()
        if "Too many sign-in" in t.content():
            break
    else:
        raise AssertionError("Throttle")
    print("Throttle passed")
    assert not errors, errors
