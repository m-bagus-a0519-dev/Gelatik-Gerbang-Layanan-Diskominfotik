"""Pembantu uji peramban: login per peran, lokasi tangkapan layar, kueri basis data demo."""
import asyncio, os, pathlib, sqlite3
from playwright.async_api import async_playwright

ROOT = pathlib.Path(__file__).resolve().parents[2]
BASE = os.environ.get('PORTAL_URL', 'http://127.0.0.1:8123')
SHOTS = pathlib.Path(os.environ.get('SHOTS_DIR', ROOT / 'storage' / 'app' / 'browser-shots'))
SHOTS.mkdir(parents=True, exist_ok=True)
DB = pathlib.Path(os.environ.get('PORTAL_DB', ROOT / 'database' / 'database.sqlite'))
q = lambda sql: sqlite3.connect(DB).execute(sql).fetchall()

# PDF kecil untuk isian unggah yang hanya menerima PDF (mis. surat permohonan di kartu layanan).
PDF = SHOTS / 'contoh.pdf'
PDF.write_bytes(b'%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n')

async def launch(p):
    exe = os.environ.get('CHROME')
    return await p.chromium.launch(executable_path=exe, args=['--no-sandbox']) if exe else await p.chromium.launch()

async def login(b, email):
    # Rute /login dibatasi 10 kali per menit per IP: beri jeda ±1 menit bila menjalankan beberapa skrip berturut-turut.
    ctx = await b.new_context(viewport={'width': 1440, 'height': 900})
    pg = await ctx.new_page()
    errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None)
    await pg.goto(BASE + '/login'); await pg.fill('input[type=email]', email); await pg.fill('input[type=password]', 'password')
    await pg.click('[role=dialog] button[type=submit]'); await pg.wait_for_url('**/beranda')
    return ctx, pg, errs


def switch_on(*keys):
    """Nyalakan sakelar fitur beku untuk uji ini, lalu bersihkan cache sakelar."""
    import subprocess
    con = sqlite3.connect(DB)
    con.executemany("update feature_switches set status='active' where key=?", [(k,) for k in keys])
    con.commit(); con.close()
    subprocess.run(['php', 'artisan', 'cache:clear'], cwd=ROOT, capture_output=True)
