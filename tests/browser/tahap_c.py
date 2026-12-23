"""Uji Tahap C: pemberitahuan tim → OPD (kirim, beranda, konfirmasi), unduh paket dokumen, unduh panduan AI dari penyusun."""
import asyncio, os, zipfile
from common import switch_on, BASE, SHOTS, launch, login, q
from playwright.async_api import async_playwright

async def main():
    switch_on('panduan_ai')
    async with async_playwright() as p:
        b = await launch(p)

        # 1. Admin sub-tim uji keamanan mengirim pemberitahuan ke BKD dan Dinkes.
        ctx, pg, errs = await login(b, 'uji.keamanan@spbe.test')
        await pg.get_by_role('link', name='Pemberitahuan ke OPD').click(); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Pemberitahuan baru').click()
        dlg = pg.get_by_role('dialog')
        await dlg.locator('select').select_option('pemeriksaan')
        await dlg.get_by_placeholder('Mis. Pemindaian kerentanan situs OPD').fill('Pemindaian kerentanan situs OPD')
        await dlg.locator('textarea').fill('Tim akan memindai situs OPD pada 15–16 Desember.\nMohon tidak memperbarui situs selama pemindaian.')
        await dlg.locator('input[type=date]').nth(0).fill('2026-12-15')
        await dlg.locator('input[type=date]').nth(1).fill('2026-12-16')
        await dlg.get_by_placeholder('Cari OPD').fill('kepegawaian')
        await dlg.get_by_label('Badan Kepegawaian Daerah').check()
        await dlg.get_by_placeholder('Cari OPD').fill('kesehatan')
        await dlg.get_by_label('Dinas Kesehatan').check()
        await pg.screenshot(path=SHOTS / 'pemberitahuan-buat.png')
        await dlg.get_by_role('button', name='Kirim ke 2 OPD').click()
        await pg.wait_for_url('**/pemberitahuan/*'); await pg.wait_for_load_state('networkidle')
        await pg.screenshot(path=SHOTS / 'pemberitahuan-detail-tim.png', full_page=True)
        sender_errs = list(errs)
        await ctx.close()

        # 2. OPD BKD melihat di beranda, membuka, mengonfirmasi, lalu mengunduh paket dokumen permohonannya.
        ctx, pg, errs = await login(b, 'opd.bkd@spbe.test')
        await pg.wait_for_load_state('networkidle')
        await pg.screenshot(path=SHOTS / 'pemberitahuan-beranda-opd.png', full_page=True)
        await pg.get_by_role('link', name='Pemindaian kerentanan situs OPD').first.click(); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Sudah kami terima').click(); await pg.wait_for_timeout(800)
        await pg.screenshot(path=SHOTS / 'pemberitahuan-opd-terkonfirmasi.png', full_page=True)
        rid = q("select r.id from service_requests r join users u on u.opd_id = r.opd_id where u.email='opd.bkd@spbe.test' and r.status != 'draft' order by r.id limit 1")[0][0]
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        async with pg.expect_download() as dl:
            await pg.get_by_role('link', name='Unduh paket dokumen').click()
        d = await dl.value
        zpath = SHOTS / d.suggested_filename
        await d.save_as(zpath)
        names = zipfile.ZipFile(zpath).namelist()
        html = zipfile.ZipFile(zpath).read('ringkasan.html').decode()
        (SHOTS / 'ringkasan-opd.html').write_text(html)
        opd_errs = list(errs)
        await ctx.close()

        # 3. Admin website mengunduh panduan AI dari penyusun.
        ctx, pg, errs = await login(b, 'adminweb@spbe.test')
        await pg.get_by_role('link', name='Penyusun layanan').click(); await pg.wait_for_load_state('networkidle')
        async with pg.expect_download() as dl:
            await pg.get_by_role('link', name='Unduh panduan AI').click()
        guide = (await (await dl.value).path()).read_text()
        await pg.goto(BASE + '/penyusun/1/versi/1'); await pg.wait_for_load_state('networkidle')
        await pg.screenshot(path=SHOTS / 'penyusun-panduan-ai.png')
        web_errs = list(errs)
        await ctx.close()

        # Ringkasan ZIP dilihat di peramban agar tampilannya bisa diperiksa.
        ctx = await b.new_context(viewport={'width': 1000, 'height': 1200}); pg = await ctx.new_page()
        await pg.goto((SHOTS / 'ringkasan-opd.html').as_uri()); await pg.screenshot(path=SHOTS / 'ringkasan-opd.png', full_page=True)
        await b.close()

        acks = q("select o.name, ao.acknowledged_at is not null from announcement_opd ao join opds o on o.id = ao.opd_id order by o.name")
        print('konfirmasi =>', acks)
        print('isi zip =>', names)
        print('panduan AI memuat KIUF-FUNGSI =>', '`KIUF-FUNGSI`' in guide)
        print('galat =>', sender_errs, opd_errs, web_errs)
        assert ('Badan Kepegawaian Daerah', 1) in acks and ('Dinas Kesehatan', 0) in acks
        assert 'ringkasan.html' in names and 'Salinan untuk OPD' in html
        assert '`KIUF-FUNGSI`' in guide
        assert not sender_errs and not opd_errs and not web_errs
        print('LULUS')

asyncio.run(main())
