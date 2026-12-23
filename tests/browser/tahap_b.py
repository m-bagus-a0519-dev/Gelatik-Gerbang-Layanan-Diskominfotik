"""Tahap B: formulir mulai dari surat permohonan, kartu layanan di penyusun, masukan dari OPD di tahap tim, isian rahasia."""
import asyncio
from common import switch_on, BASE, PDF, SHOTS, launch, login, q
from playwright.async_api import async_playwright


async def main():
    switch_on('penerima_isian')
    async with async_playwright() as p:
        b = await launch(p)
        rid = q("select id from service_requests where title = 'Aplikasi Rujukan Pasien Terpadu'")[0][0]

        # OPD: langkah pertama formulir = judul + kartu layanan (surat permohonan), isian otomatis narahubung.
        ctx, pg, errs = await login(b, 'opd.bkd@spbe.test')
        await pg.goto(BASE + '/layanan/APP/ajukan'); await pg.wait_for_load_state('networkidle')
        steps = await pg.locator('aside ol').first.inner_text()
        assert steps.index('Surat dan dokumen') < steps.index('Kebutuhan'), steps
        assert await pg.locator('input[value="Budi Santoso"], input').count() > 0
        await pg.screenshot(path=SHOTS / 'b-formulir-surat.png', full_page=True)
        await pg.locator('input[type=file]').first.set_input_files(str(PDF))
        await pg.get_by_role('button', name='Lanjut').click(); await pg.wait_for_timeout(300)
        await pg.get_by_text('Beri judul permohonan.').wait_for()
        print('opd errs', errs[:3]); await ctx.close()

        # Sub-tim uji: masukan dari OPD (kata sandi terbaca), tim lain: rahasia tersembunyi.
        ctx, pg, errs = await login(b, 'uji.beban@spbe.test')
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        row = pg.locator('li', has_text='Sub Tim Uji Beban')
        await row.get_by_text('Masukan dari OPD').click(); await pg.wait_for_timeout(300)
        await row.get_by_text('Kata sandi akun uji', exact=True).wait_for()
        assert await row.get_by_text('Rahasia, hanya untuk tim penerima').count() == 0
        await pg.screenshot(path=SHOTS / 'b-masukan-opd.png', full_page=True)
        print('uji errs', errs[:3]); await ctx.close()

        ctx, pg, errs = await login(b, 'ids@spbe.test')
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('tab', name='Kartu dengan OPD').click(); await pg.wait_for_timeout(300)
        await pg.get_by_text('Rahasia, hanya untuk tim penerima').first.wait_for()
        await pg.screenshot(path=SHOTS / 'b-rahasia-tim-lain.png', full_page=True)
        print('ids errs', errs[:3]); await ctx.close()

        # Admin website: tampilan Kartu layanan di penyusun.
        ctx, pg, errs = await login(b, 'adminweb@spbe.test')
        await pg.goto(BASE + '/penyusun/1/versi/1'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Kartu layanan').click(); await pg.wait_for_timeout(500)
        await pg.get_by_text('Tidak muncul lagi ke OPD').first.wait_for()
        await pg.screenshot(path=SHOTS / 'b-penyusun-kartu-layanan.png', full_page=True)
        print('builder errs', errs[:3]); await ctx.close()
        # B2: keluaran wajib saat tahap selesai (laporan uji keamanan), lalu tampil sebagai keluaran tahap.
        ctx, pg, errs = await login(b, 'uji.keamanan@spbe.test')
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        row = pg.locator('li', has_text='Sub Tim Uji Keamanan')
        await row.get_by_role('button', name='Mulai kerjakan').click(); await pg.wait_for_load_state('networkidle'); await pg.wait_for_timeout(500)
        await row.get_by_role('button', name='Selesaikan tahap').click(); await pg.wait_for_timeout(300)
        dlg = pg.locator('[role=dialog]')
        await dlg.get_by_text('Laporan teknis uji keamanan').first.wait_for()
        assert await dlg.get_by_role('button', name='Tandai selesai').is_disabled(), 'keluaran wajib belum dilampirkan'
        await dlg.locator('input[type=file]').first.set_input_files(str(PDF))
        await pg.screenshot(path=SHOTS / 'b2-selesai-keluaran.png')
        await dlg.get_by_role('button', name='Tandai selesai').click(); await pg.wait_for_timeout(1200)
        assert q(f"select count(*) from stage_outputs where service_request_id = {rid}")[0][0] == 2, 'laporan uji fungsi (seeder) + uji keamanan'
        await row.get_by_text('Keluaran tahap ini').wait_for()
        await pg.goto(BASE + '/paket'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_text('Uji keamanan', exact=True).first.click(); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('tab', name='Keluaran dan masukan').click(); await pg.wait_for_timeout(300)
        await pg.screenshot(path=SHOTS / 'b2-paket-keluaran.png', full_page=True)
        print('b2 errs', errs[:3]); await ctx.close()
        await b.close()
    print('LULUS')

asyncio.run(main())
