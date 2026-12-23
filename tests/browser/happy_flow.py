"""Alur utuh lintas peran: admin web menyusun draf, OPD mengajukan subdomain, verifikasi, tim infra, konsolidasi."""
import asyncio
from common import BASE, PDF, ROOT, SHOTS, launch, login, q
from playwright.async_api import async_playwright

async def main():
    async with async_playwright() as p:
        b = await launch(p)
        ctx, pg, errs = await login(b, 'adminweb@spbe.test')
        await pg.goto(BASE+'/penyusun/1/versi/1'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Buat draf dari versi ini').click(); await pg.wait_for_url('**/versi/*'); await pg.wait_for_load_state('networkidle')
        print('url', pg.url)
        await pg.get_by_role('button', name='Editor diagram').click(); await pg.wait_for_timeout(800)
        await pg.screenshot(path=SHOTS / 'builder-diagram.png')
        await pg.get_by_role('button', name='Rapikan').click(); await pg.wait_for_timeout(1200)
        await pg.screenshot(path=SHOTS / 'builder-diagram-rapi.png')
        # pilih tahap Uji beban -> panel
        await pg.get_by_text('Uji beban', exact=True).first.click(); await pg.wait_for_timeout(400)
        await pg.screenshot(path=SHOTS / 'builder-diagram-panel.png')
        await pg.get_by_role('button', name='Simpan draf').click(); await pg.wait_for_timeout(1000)
        print('builder errs', errs[:5]); await ctx.close()

        # OPD: ajukan subdomain
        ctx, pg, errs = await login(b, 'opd.bappeda@spbe.test')
        await pg.goto(BASE+'/layanan'); await pg.wait_for_load_state('networkidle')
        await pg.screenshot(path=SHOTS / 'opd-katalog.png')
        await pg.goto(BASE+'/layanan/SUB/ajukan'); await pg.wait_for_load_state('networkidle')
        # Langkah 1 (Tahap B): judul + kartu layanan Surat permohonan (hanya PDF), lalu kebutuhan, lalu kirim.
        await pg.get_by_role('button', name='Lanjut').click(); await pg.wait_for_timeout(300)
        await pg.screenshot(path=SHOTS / 'opd-ajukan-validasi.png')
        await pg.locator('input').first.fill('Subdomain e-musrenbang.lampungprov.go.id')
        await pg.locator('input[type=file]').first.set_input_files(str(PDF))
        await pg.locator('textarea').first.fill('Subdomain untuk aplikasi musrenbang daring.')
        await pg.screenshot(path=SHOTS / 'opd-ajukan-dokumen.png', full_page=True)
        await pg.get_by_role('button', name='Lanjut').click(); await pg.wait_for_timeout(300)
        await pg.get_by_role('button', name='Subdomain baru').click()
        inputs = pg.locator('input:not([type=file])')
        await inputs.nth(0).fill('emusrenbang'); await inputs.nth(1).fill('103.10.20.31')
        await pg.screenshot(path=SHOTS / 'opd-ajukan.png')
        await pg.get_by_role('button', name='Lanjut').click(); await pg.wait_for_timeout(300)
        await pg.get_by_role('button', name='Kirim permohonan').click(); await pg.wait_for_url('**/permohonan/*'); await pg.wait_for_load_state('networkidle')
        rid = pg.url.rsplit('/',1)[1]; print('created', rid)
        await pg.wait_for_timeout(500); await pg.screenshot(path=SHOTS / 'opd-terkirim.png')
        print('opd errs', errs[:5]); await ctx.close()

        # Verifikator: berkas lengkap
        ctx, pg, errs = await login(b, 'verifikasi@spbe.test')
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Berkas lengkap').first.click(); await pg.wait_for_timeout(300)
        await pg.locator('[role=dialog] textarea').fill('Lengkap.'); await pg.screenshot(path=SHOTS / 'ver-dialog.png')
        await pg.get_by_role('button', name='Teruskan ke tim').click(); await pg.wait_for_timeout(1200)
        print('ver errs', errs[:5]); await ctx.close()

        # Infra: mulai, munculkan pesan, selesai
        ctx, pg, errs = await login(b, 'infra@spbe.test')
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Mulai kerjakan').first.click(); await pg.wait_for_timeout(1000)
        await pg.get_by_role('button', name='Selesaikan langkah').first.click(); await pg.wait_for_timeout(300)
        await pg.locator('[role=dialog] textarea').first.fill('Subdomain sudah aktif.')
        await pg.get_by_role('button', name='Tandai selesai').last.click(); await pg.wait_for_timeout(1200)
        await pg.get_by_text('Peta alur lengkap').click(); await pg.wait_for_timeout(800)
        await pg.screenshot(path=SHOTS / 'tim-peta.png')
        print('infra errs', errs[:5]); await ctx.close()

        ctx, pg, errs = await login(b, 'verifikasi2@spbe.test')
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Kirim hasil akhir').first.click(); await pg.wait_for_timeout(300)
        await pg.locator('[role=dialog] input[placeholder="https://"]').fill('https://emusrenbang.lampungprov.go.id')
        await pg.get_by_role('button', name='Kirim hasil akhir').last.click(); await pg.wait_for_timeout(1200)
        await pg.screenshot(path=SHOTS / 'selesai.png')
        print('kons errs', errs[:5]); await ctx.close()
        await b.close()
        assert q(f'select status from service_requests where id={rid}') == [('selesai',)], 'permohonan belum selesai'
        print('LULUS')
asyncio.run(main())
