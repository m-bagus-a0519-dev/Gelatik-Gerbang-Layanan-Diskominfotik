"""Uji identitas portal: superadmin mengganti nama dan logo, lalu halaman masuk dan sidebar memakai identitas baru."""
import asyncio, os
from common import BASE, SHOTS, launch, login, q
from playwright.async_api import async_playwright

LOGO = os.environ.get('LOGO', '/tmp/logo-uji.png')

async def main():
    async with async_playwright() as p:
        b = await launch(p)
        ctx, pg, errs = await login(b, 'superadmin@spbe.test')
        await pg.goto(BASE + '/admin/identitas'); await pg.wait_for_load_state('networkidle')
        await pg.locator('input').nth(0).fill('Portal SPBE Lampung')
        await pg.locator('input').nth(1).fill('Bidang Tata Kelola SPBE')
        await pg.set_input_files('input[type=file]', LOGO)
        await pg.wait_for_timeout(300)
        await pg.screenshot(path=SHOTS / 'identitas-pratinjau.png')
        await pg.get_by_role('button', name='Simpan').click(); await pg.wait_for_timeout(1200)
        await pg.screenshot(path=SHOTS / 'identitas-tersimpan.png')
        title = await pg.title()
        await ctx.close()
        guest = await b.new_context(viewport={'width': 1440, 'height': 900})
        g = await guest.new_page(); await g.goto(BASE + '/login'); await g.wait_for_load_state('networkidle')
        await g.screenshot(path=SHOTS / 'identitas-login.png')
        logo_ok = await g.evaluate("[...document.images].some(i => i.src.includes('/branding/logo') && i.naturalWidth > 0)")
        await b.close()
        print('judul tab =>', title)
        print('logo di halaman masuk =>', logo_ok)
        print('pengaturan =>', q("select key, value from site_settings order by key"))
        assert 'Portal SPBE Lampung' in title and logo_ok and not errs, errs
        print('LULUS')

asyncio.run(main())
