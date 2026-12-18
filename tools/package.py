"""Package tracked branch source plus installed Composer runtime packages."""
import argparse
import subprocess
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile

parser = argparse.ArgumentParser()
parser.add_argument('destination', type=Path)
args = parser.parse_args()
root = Path(__file__).resolve().parents[1]
required = ['vendor/autoload.php', 'vendor/dompdf/dompdf/src/Dompdf.php',
            'vendor/codeigniter4/framework/system/Boot.php', 'composer.lock',
            'public/assets/vendor/chart.umd.min.js', 'database/peakgear.sql',
            'public/assets/images/equipment-12.jpg', '.env.example']
for name in required:
    if not (root / name).is_file():
        raise SystemExit(f'Missing release dependency: {name}')
tracked = subprocess.check_output(['git','ls-files','-z'],cwd=root).decode().split('\0')
paths = {root / name for name in tracked if name}
paths.update(p for p in (root / 'vendor').rglob('*') if p.is_file())
with ZipFile(args.destination, 'w', ZIP_DEFLATED) as release:
    for path in sorted(paths):
        relative = path.relative_to(root)
        if relative.name == '.env' or '.git' in relative.parts:
            raise SystemExit(f'Unexpected private file: {relative}')
        release.write(path, 'peakgear/' + relative.as_posix())
with ZipFile(args.destination) as release:
    if release.testzip() is not None:
        raise SystemExit('Archive integrity check failed.')
print(f'{args.destination}: {len(paths)} files')
