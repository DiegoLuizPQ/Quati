#!/usr/bin/env python3
"""Development helper: rasterize the existing brand for email clients.
Requires Pillow and CairoSVG locally; the app/production build needs neither.
"""
from pathlib import Path
from io import BytesIO
import cairosvg
from PIL import Image
root = Path(__file__).resolve().parents[1]
brand = root / 'public/assets/brand'
symbol = Image.open(brand / 'symbol-light.webp').convert('RGBA')
symbol.thumbnail((88, 88), Image.Resampling.LANCZOS)
wordmark = Image.open(BytesIO(cairosvg.svg2png(url=str(brand / 'goootech-light.svg'), output_width=258, output_height=66))).convert('RGBA')
canvas = Image.new('RGB', (390, 112), 'white')
canvas.paste(symbol, (12, 12), symbol)
canvas.paste(wordmark, (116, 23), wordmark)
encoded = BytesIO()
canvas.save(encoded, format='PNG', optimize=True)
target = brand / 'email-goootech-v1.png'
if target.exists() and target.read_bytes() != encoded.getvalue():
    raise SystemExit('A logo v1 já existe com outros bytes. Crie uma nova versão de arquivo e atualize o renderer.')
target.write_bytes(encoded.getvalue())
print('Logo oficial rasterizada em public/assets/brand/email-goootech-v1.png')
