"""Image pipeline: every source PNG becomes AVIF + WebP at three widths, and the build fails if a file is over budget.
Usage: python3 scripts/images.py <folder with source PNGs>"""
import sys
from pathlib import Path
from PIL import Image

WIDTHS = (400, 800, 1200)
BUDGET_KB = {400: 30, 800: 80, 1200: 150}
src, out = Path(sys.argv[1]), Path(__file__).resolve().parent.parent / 'public/img'
out.mkdir(parents=True, exist_ok=True)
over, total_in, total_out = [], 0, 0
for path in sorted(src.glob('*.png')):
    image = Image.open(path)
    image = image.convert('RGBA' if image.mode == 'RGBA' else 'RGB')
    total_in += path.stat().st_size
    for width in WIDTHS:
        small = image.resize((width, round(image.height * width / image.width)), Image.LANCZOS) if width != image.width else image
        for ext, options in (('avif', dict(quality=58, speed=5)), ('webp', dict(quality=80, method=6))):
            target = out / f'{path.stem}-{width}.{ext}'
            small.save(target, **options)
            kb = target.stat().st_size / 1024
            total_out += kb * 1024
            if kb > BUDGET_KB[width]:
                over.append(f'{target.name}: {kb:.0f} KB, budget {BUDGET_KB[width]} KB')
print(f'{total_in / 1e6:.1f} MB of PNG in, {total_out / 1e6:.2f} MB out across all sizes and formats')
if over:
    sys.exit('Over budget:\n' + '\n'.join(over))
