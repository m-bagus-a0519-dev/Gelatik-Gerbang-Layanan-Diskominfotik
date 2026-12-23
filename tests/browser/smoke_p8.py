"""Uji asap prototype 8: semua peran membuka halaman utama di desktop dan ponsel.
Catat status HTTP, galat konsol/JS, dan halaman yang melebar melebihi layar. Hasil: storage/app/browser-shots/smoke_p8.json.
Tanpa argumen = semua akun; atau sebut akunnya: python3 smoke_p8.py verifikasi@spbe.test"""
import asyncio, json, sys
from common import *

# opd.dinkes = Admin OPD; opd.dinkes2 = rekan satu OPD yang belum terverifikasi (docs/18).
USERS = sys.argv[1:] or ['opd.dinkes@spbe.test', 'opd.dinkes2@spbe.test', 'opd.bkd@spbe.test', 'verifikasi@spbe.test', 'uji.beban@spbe.test',
         'koordinator.infra@spbe.test', 'kabid.tik@spbe.test', 'kabid.spbe@spbe.test',
         'adminweb@spbe.test', 'pimpinan@spbe.test', 'superadmin@spbe.test']
COMMON = ['/beranda', '/permohonan', '/notifikasi', '/pemberitahuan', '/layanan']
EXTRA = {
    'verifikasi@spbe.test': ['/ajukan-surat', '/ajukan-surat/SUB/3', '/titipan', '/akun/perangkat'],
    'opd.dinkes@spbe.test': ['/layanan/APP/ajukan'],
    'adminweb@spbe.test': ['/penyusun', '/paket', '/tim', '/admin/pengguna', '/admin/pengguna?tab=menunggu', '/admin/akses-api'],
    'superadmin@spbe.test': ['/admin/pengguna', '/admin/sakelar', '/admin/audit', '/admin/identitas', '/admin/email', '/admin/tema', '/akun/perangkat', '/admin/akses-api', '/titipan', '/tim', '/paket', '/penyusun'],
    'koordinator.infra@spbe.test': ['/paket', '/tim'],
    'kabid.tik@spbe.test': ['/paket', '/tim'],
    'kabid.spbe@spbe.test': ['/paket', '/tim'],
    'pimpinan@spbe.test': ['/tim', '/paket'],
}
REQ = [r[0] for r in q('select id from service_requests order by id')]
VERS = q("select service_id, id from service_versions where status='draft' limit 1") or q("select service_id, id from service_versions limit 1")
PKG = q('select id from packages order by id limit 1')

async def visit(pg, url, errs, viewport):
    errs.clear()
    resp = await pg.goto(BASE + url)
    await pg.wait_for_load_state('networkidle')
    over = await pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth')
    return {'url': url, 'vp': viewport, 'status': resp.status if resp else None, 'errors': list(errs)[:3], 'overflow_px': over}

async def check_guest(b, out):
    """Halaman depan publik '/' untuk tamu: tanpa galat, tidak melebar di 1440/390, dialog Masuk & Ajukan terbuka."""
    ctx = await b.new_context(viewport={'width': 1440, 'height': 900})
    pg = await ctx.new_page()
    errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None)
    for vp, size in (('desktop', (1440, 900)), ('ponsel', (390, 844))):
        await pg.set_viewport_size({'width': size[0], 'height': size[1]})
        r = await visit(pg, '/', errs, vp)
        r['user'] = 'tamu'
        out.append(r)
        if vp == 'desktop' and r['status'] == 200:
            errs.clear()
            await pg.get_by_role('button', name='Masuk').first.click()
            await pg.get_by_text('Masuk ke portal').wait_for(timeout=3000)
            await pg.keyboard.press('Escape')
            ajukan = pg.get_by_role('button', name='Ajukan').first
            if await ajukan.count():
                await ajukan.click()
                await pg.get_by_text('Masuk untuk mengajukan').wait_for(timeout=3000)
                await pg.keyboard.press('Escape')
            if errs:
                out.append({'url': '/ (dialog masuk)', 'vp': vp, 'status': 'dialog', 'errors': list(errs)[:3], 'overflow_px': 0, 'user': 'tamu'})
        if vp == 'ponsel' and r['status'] == 200:
            # Di HP (390px): tidak ada Cara kerja; ketuk ubin unggulan membuka dialog masuk (docs/16 §10).
            cara_kerja_vis = await pg.locator('#cara-kerja').is_visible()
            tile = pg.locator('[data-featured-tile]').first
            if cara_kerja_vis:
                out.append({'url': '/ (hp cara kerja)', 'vp': vp, 'status': 'layout', 'errors': ['Cara kerja tampil di HP'], 'overflow_px': 0, 'user': 'tamu'})
            # Ajakan memasang aplikasi terbuka sendiri di HP dan menutupi halaman: tutup dulu.
            nanti = pg.get_by_role('button', name='Nanti')
            try:
                await nanti.wait_for(timeout=3000)
                await nanti.click()
                await nanti.wait_for(state='hidden')
            except Exception:
                pass
            if await tile.count() and await tile.is_visible():
                await tile.click()
                await pg.get_by_text('Masuk untuk mengajukan').wait_for(timeout=3000)
                await pg.keyboard.press('Escape')
    await ctx.close()

async def main():
    out = []
    async with async_playwright() as p:
        b = await launch(p)
        await check_guest(b, out)
        for i, u in enumerate(USERS):
            ctx, pg, errs = await login(b, u)
            urls = COMMON + EXTRA.get(u, []) + [f'/permohonan/{r}' for r in REQ]
            if u in ('adminweb@spbe.test', 'superadmin@spbe.test') and VERS:
                urls.append(f'/penyusun/{VERS[0][0]}/versi/{VERS[0][1]}')
            if u in ('adminweb@spbe.test',) and PKG:
                urls.append(f'/paket/{PKG[0][0]}')
            for vp, size in (('desktop', (1440, 900)), ('ponsel', (390, 844))):
                await pg.set_viewport_size({'width': size[0], 'height': size[1]})
                for url in urls:
                    try:
                        r = await visit(pg, url, errs, vp)
                    except Exception as e:
                        r = {'url': url, 'vp': vp, 'status': 'EXC', 'errors': [str(e)[:200]], 'overflow_px': 0}
                    r['user'] = u
                    out.append(r)
                    # Menu admin menyempit dan tersimpan setelah muat ulang (docs/16 §10).
                    if vp == 'desktop' and u == 'adminweb@spbe.test' and url == '/beranda' and r['status'] == 200:
                        btn = pg.get_by_role('button', name='Sempitkan menu samping')
                        if await btn.count():
                            await btn.click()
                            await pg.reload()
                            await pg.wait_for_load_state('networkidle')
                            if not await pg.get_by_role('button', name='Lebarkan menu samping').count():
                                out.append({'url': '/beranda (menuSempit)', 'vp': vp, 'status': 'state', 'errors': ['menuSempit tidak tersimpan'], 'overflow_px': 0, 'user': u})
                            else:
                                await pg.get_by_role('button', name='Lebarkan menu samping').click()
                    # Detail permohonan: klik setiap langkah di diagram (desktop) dan pastikan tanpa galat.
                    if vp == 'desktop' and url.startswith('/permohonan/') and r['status'] == 200:
                        errs.clear()
                        nodes = pg.locator('[data-track-node], button[aria-pressed]')
                        n = await nodes.count()
                        for k in range(min(n, 8)):
                            try: await nodes.nth(k).click(timeout=3000)
                            except Exception: pass
                        if errs: out.append({'url': url + ' (klik langkah)', 'vp': vp, 'status': 'klik', 'errors': list(errs)[:3], 'overflow_px': 0, 'user': u})
                    if r['status'] == 200 and (r['errors'] or r['overflow_px'] > 2):
                        await pg.screenshot(path=str(SHOTS / f"p8_{u.split('@')[0]}_{vp}_{url.strip('/').replace('/', '_') or 'root'}.png"))
            await ctx.close()
        await b.close()
    (SHOTS / 'smoke_p8.json').write_text(json.dumps(out, ensure_ascii=False, indent=1))
    # 403 = penolakan yang benar (bukan haknya); pesan konsolnya bukan masalah.
    for r in out:
        if r['status'] == 403: r['errors'] = [e for e in r['errors'] if '403 (Forbidden)' not in e]
    bad = [r for r in out if r['status'] not in (200, 403) or r['errors'] or r['overflow_px'] > 2]
    print(f'{len(out)} kunjungan, {len(bad)} bermasalah')
    for r in bad: print(r['user'].split('@')[0], r['vp'], r['url'], r['status'], r['overflow_px'], r['errors'][:1])

asyncio.run(main())
