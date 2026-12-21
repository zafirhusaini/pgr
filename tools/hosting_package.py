"""Build a safe InfinityFree upload tree from the local release archive.

Run from the checkout: python tools/hosting_package.py local.zip hosting.zip.
Only htdocs/ contents are uploaded; offline/ stays local.
"""
import argparse
import hashlib
from pathlib import Path, PurePosixPath
from zipfile import ZIP_DEFLATED, ZipFile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("local", type=Path)
parser.add_argument("hosting", type=Path)
args = parser.parse_args()
if args.local.resolve() == args.hosting.resolve():
    parser.error("Input and output must differ.")
root = Path(__file__).resolve().parents[1]
limit_by_type = {".php": 1_000_000, ".js": 1_000_000, ".html": 1_000_000}
needed = {
    "htdocs/.htaccess", "htdocs/index.php", "htdocs/private/vendor/autoload.php",
    "htdocs/private/vendor/codeigniter4/framework/system/Boot.php",
    "htdocs/private/vendor/dompdf/dompdf/src/Dompdf.php",
    "htdocs/uploads/equipment/.htaccess", "offline/database/peakgear.sql",
    "offline/.env.hosting.example",
}
files = {}

def add(name, data):
    if name in files:
        raise ValueError(f"Duplicate archive entry {name}")
    path = PurePosixPath(name)
    if name.startswith("htdocs/"):
        limit = 10_000 if path.name == ".htaccess" else limit_by_type.get(path.suffix.lower(), 10_000_000)
        if len(data) > limit:
            raise ValueError(f"{name}: {len(data)} bytes exceeds {limit}")
    files[name] = data

with ZipFile(args.local) as local:
    for item in local.infolist():
        if item.is_dir():
            continue
        path = PurePosixPath(item.filename)
        if not path.parts or path.parts[0] != "peakgear" or ".." in path.parts or "\\" in item.filename:
            raise ValueError(f"Unsafe archive path: {item.filename}")
        path = path.relative_to("peakgear")
        top = path.parts[0]
        if path.name == ".env" or ".git" in path.parts or path.name.startswith("sess_"):
            raise ValueError(f"Private or runtime file in source archive: {path}")
        data = local.read(item)
        if top == "public":
            dest = "htdocs/" + str(path.relative_to("public"))
            if dest == "htdocs/index.php":
                old = b"FCPATH . '../app/Config/Paths.php'"
                if data.count(old) != 1:
                    raise ValueError("Unexpected front controller; refusing to rewrite")
                data = data.replace(old, b"FCPATH . 'private/app/Config/Paths.php'")
                # The front controller requires private config and a real production environment.
                marker = b"$paths = new Paths();"
                guard = b"""define('PEAKGEAR_HOSTED', true);
ini_set('display_errors', '0');
if (!is_file(FCPATH . 'private/.env') || !is_file(FCPATH . 'private/.htaccess')) {
    http_response_code(503);
    exit('PeakGear is not configured.');
}
$_SERVER['CI_ENVIRONMENT'] = $_ENV['CI_ENVIRONMENT'] = 'production';
"""
                if data.count(marker) != 1:
                    raise ValueError("Unexpected bootstrap")
                data = data.replace(marker, guard + marker)
        elif top in ("app", "vendor", "composer.json", "composer.lock"):
            dest = "htdocs/private/" + str(path)
        elif top == "writable":
            if path.name != "index.html":
                continue
            dest = "htdocs/private/" + str(path)
        elif top in ("HOSTING.md", "README.md", "database", "licenses", "IMAGE_CREDITS.md", "docs", ".env.hosting.example"):
            dest = "offline/" + str(path)
        else:
            continue
        add(dest, data)

add("htdocs/private/.htaccess", b"Require all denied\n")
# Dompdf needs a private temp directory that PHP can write without system /tmp.
if "htdocs/private/writable/pdf/index.html" not in files:
    add("htdocs/private/writable/pdf/index.html", b"")
if not needed.issubset(files):
    raise ValueError(f"Missing runtime files: {sorted(needed - files.keys())}")
# No vendor internals may override the private deny rule.
for name in files:
    if name.startswith("htdocs/private/") and name.endswith("/.htaccess") and name != "htdocs/private/.htaccess":
        if b"Require all granted" in files[name] or b"Allow from all" in files[name]:
            raise ValueError(f"Unsafe vendor override: {name}")
manifest = "\n".join(f"{hashlib.sha256(data).hexdigest()}  {name}" for name, data in sorted(files.items())) + "\n"
add("offline/MANIFEST.sha256", manifest.encode())
args.hosting.parent.mkdir(parents=True, exist_ok=True)
with ZipFile(args.hosting, "w", ZIP_DEFLATED) as host:
    for name, data in sorted(files.items()):
        host.writestr(name, data)
with ZipFile(args.hosting) as host:
    if host.testzip() is not None:
        raise RuntimeError("Archive CRC check failed")
print(f"{args.hosting}: {sum(n.startswith('htdocs/') for n in files)} upload files, "
      f"{sum(len(d) for n,d in files.items() if n.startswith('htdocs/')):,} uncompressed bytes")
