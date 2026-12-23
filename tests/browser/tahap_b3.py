"""Tahap B3: uji jalan di penyusun, tabel isian berulang dan isian bersyarat di formulir, tab permohonan di layar sempit."""
import asyncio, json
from common import BASE, SHOTS, launch, login, q
from playwright.async_api import async_playwright


async def main():
    async with async_playwright() as p:
        b = await launch(p)

        # Admin website: Uji jalan, klik tahap Uji keamanan sebagai tim internal.
        ctx, pg, errs = await login(b, 'adminweb@spbe.test')
        await pg.goto(BASE + '/penyusun/1/versi/1'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Uji jalan').click(); await pg.wait_for_timeout(800)
        dlg = pg.locator('[role=dialog]')
        await dlg.get_by_text('Formulir: judul dan kartu layanan dulu').wait_for()
        await dlg.get_by_text('Uji keamanan', exact=True).first.click(); await pg.wait_for_timeout(300)
        await dlg.get_by_role('radio', name='Tim internal').click(); await pg.wait_for_timeout(300)
        await dlg.get_by_text('Laporan teknis uji keamanan (wajib), lampiran resmi').wait_for()
        await dlg.get_by_text('Dari OPD: Kata sandi akun uji (rahasia)').wait_for()
        await pg.screenshot(path=SHOTS / 'b3-uji-jalan.png')
        print('builder errs', errs[:3]); await ctx.close()

        # OPD: Fasilitas rapat daring, tabel narasumber dan isian bersyarat.
        ctx, pg, errs = await login(b, 'opd.bkd@spbe.test')
        await pg.goto(BASE + '/layanan/RPT/ajukan'); await pg.wait_for_load_state('networkidle')
        await pg.locator('input').first.fill('Rapat koordinasi SPBE')
        box = lambda label: pg.locator('div.space-y-1\\.5', has_text=label).first
        await box('Nama kegiatan').locator('input').fill('Rakor SPBE')
        await box('Tanggal').locator('input').fill('2026-12-20')
        await box('Jam mulai dan selesai').locator('input').fill('09.00–11.00 WIB')
        await box('Perkiraan peserta').locator('input').fill('40')
        await pg.get_by_label('Nama baris 1').fill('Bu Rina'); await pg.get_by_label('Email baris 1').fill('rina@x.go.id')
        await pg.get_by_role('button', name='Tambah baris').click(); await pg.get_by_label('Nama baris 2').fill('Pak Andi')
        assert await pg.get_by_text('Email penerima rekaman').count() == 0, 'isian bersyarat tersembunyi'
        await box('Rapat perlu direkam').get_by_role('radio', name='Ya').click()
        await pg.get_by_text('Email penerima rekaman').wait_for()
        await box('Email penerima rekaman').locator('input').fill('humas@x.go.id')
        await pg.screenshot(path=SHOTS / 'b3-formulir-tabel.png', full_page=True)
        await pg.get_by_role('button', name='Lanjut').click(); await pg.wait_for_timeout(300)
        await pg.get_by_role('button', name='Kirim permohonan').click(); await pg.wait_for_url('**/permohonan/*'); await pg.wait_for_load_state('networkidle')
        rows = json.loads(q("select responses from card_instances where service_card_key = 'rapat' order by id desc limit 1")[0][0])
        assert rows['narasumber'] == [{'nama': 'Bu Rina', 'email': 'rina@x.go.id'}, {'nama': 'Pak Andi'}], rows
        assert rows['email_rekaman'] == 'humas@x.go.id', rows
        print('opd errs', errs[:3]); await ctx.close()

        # Layar sempit: tab permohonan menjadi daftar pilihan.
        ctx = await b.new_context(viewport={'width': 390, 'height': 844})
        pg = await ctx.new_page()
        await pg.goto(BASE + '/login'); await pg.fill('input[type=email]', 'verifikasi@spbe.test'); await pg.fill('input[type=password]', 'password')
        await pg.click('button[type=submit]'); await pg.wait_for_url('**/beranda')
        rid = q("select id from service_requests where title = 'Aplikasi Rujukan Pasien Terpadu'")[0][0]
        await pg.goto(f'{BASE}/permohonan/{rid}'); await pg.wait_for_load_state('networkidle')
        sel = pg.get_by_label('Pilih tab')
        await sel.select_option('riwayat'); await pg.wait_for_timeout(300)
        await pg.screenshot(path=SHOTS / 'b3-tab-sempit.png')
        await ctx.close()
        await b.close()
    print('LULUS')

asyncio.run(main())
