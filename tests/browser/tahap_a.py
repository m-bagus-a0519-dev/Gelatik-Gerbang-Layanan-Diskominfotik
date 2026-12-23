"""Uji Tahap A: keanggotaan banyak tim, pantauan koordinator, pengalih akun demo, pengelola paket, dan akun dengan keanggotaan."""
import asyncio
from common import BASE, SHOTS, launch, login, q
from playwright.async_api import async_playwright


async def main():
    async with async_playwright() as p:
        b = await launch(p)
        errs_all = []

        # 1. Hendro: anggota Sub Tim Uji Beban sekaligus koordinator Tim Infrastruktur.
        ctx, pg, errs = await login(b, 'koordinator.infra@spbe.test')
        await pg.set_viewport_size({'width': 1440, 'height': 1000})
        await pg.wait_for_load_state('networkidle')
        await pg.get_by_text('Pantauan Tim Infrastruktur', exact=False).first.wait_for()
        await pg.screenshot(path=str(SHOTS / 'a-1-beranda-hendro.png'), full_page=True)
        await pg.get_by_role('button', name='Hendro Kusuma').first.click()
        await pg.get_by_text('Sub Tim Uji Beban').first.wait_for()
        await pg.get_by_text('Ganti akun demo').click()
        await pg.wait_for_timeout(300)
        await pg.screenshot(path=str(SHOTS / 'a-2-menu-akun.png'))
        await pg.get_by_role('menuitem', name='Nadia Putri').click()
        await pg.wait_for_load_state('networkidle')
        await pg.get_by_text('Nadia Putri').first.wait_for()
        errs_all += errs
        await ctx.close()

        # 2. Koordinator KIUF menunjuk pengelola paket Sub Tim Uji Keamanan.
        ctx, pg, errs = await login(b, 'koordinator.kiuf@spbe.test')
        await pg.set_viewport_size({'width': 1440, 'height': 1000})
        await pg.get_by_role('link', name='Tim dan sub-tim').click(); await pg.wait_for_load_state('networkidle')
        row = pg.locator('div.flex', has=pg.get_by_text('Sub Tim Uji Keamanan', exact=True)).filter(has=pg.get_by_role('button', name='Pengelola paket')).last
        await row.get_by_role('button', name='Pengelola paket').click()
        dlg = pg.get_by_role('dialog')
        await dlg.get_by_label('Rahmat Hidayat').check()
        await pg.screenshot(path=str(SHOTS / 'a-3-pengelola-paket.png'))
        await dlg.get_by_role('button', name='Simpan').click(); await pg.wait_for_timeout(800)
        await pg.screenshot(path=str(SHOTS / 'a-4-halaman-tim.png'), full_page=True)
        errs_all += errs
        await ctx.close()
        managers = q("select u.email from team_memberships m join users u on u.id = m.user_id where m.is_package_manager = 1")

        # 3. Yusuf (bukan pengelola) membuka paket timnya: hanya lihat.
        ctx, pg, errs = await login(b, 'uji.keamanan@spbe.test')
        await pg.set_viewport_size({'width': 1440, 'height': 1000})
        pid = q("select id from packages where code = 'uji-keamanan'")[0][0]
        await pg.goto(f'{BASE}/paket/{pid}'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_text('Hanya lihat.', exact=False).wait_for()
        assert await pg.get_by_role('button', name='Simpan paket').count() == 0
        await pg.screenshot(path=str(SHOTS / 'a-5-paket-hanya-lihat.png'))
        errs_all += errs
        await ctx.close()

        # 4. Admin website menambah keanggotaan: Tono menjadi juga koordinator Tim PSE.
        ctx, pg, errs = await login(b, 'adminweb@spbe.test')
        await pg.set_viewport_size({'width': 1440, 'height': 1000})
        await pg.get_by_role('link', name='Akun pengguna').click(); await pg.wait_for_load_state('networkidle')
        await pg.locator('tr', has_text='Tono Wibowo').get_by_role('button', name='Ubah akun').click()
        dlg = pg.get_by_role('dialog')
        await dlg.get_by_role('button', name='Tambah keanggotaan').click()
        await dlg.get_by_label('Tim 2', exact=True).select_option(label='Tim Pendaftaran Penyelenggara Sistem Elektronik')
        await dlg.get_by_label('Peran di tim 2').select_option('koordinator')
        await pg.screenshot(path=str(SHOTS / 'a-6-akun-keanggotaan.png'))
        await dlg.get_by_role('button', name='Simpan').click(); await pg.wait_for_timeout(800)
        errs_all += errs
        await ctx.close()
        tono = q("select t.code, m.role from team_memberships m join users u on u.id = m.user_id join teams t on t.id = m.team_id where u.email = 'uji.beban@spbe.test' order by m.id")
        await b.close()

        print('pengelola paket =>', managers)
        print('keanggotaan Tono =>', tono)
        print('galat =>', errs_all)
        assert managers == [('uji.keamanan2@spbe.test',)]
        assert tono == [('KIUF-BEBAN', 'anggota'), ('PSE', 'koordinator')]
        assert not errs_all
        print('LULUS')

asyncio.run(main())
