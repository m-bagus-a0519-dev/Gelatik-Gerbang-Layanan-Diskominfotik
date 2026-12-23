"""Uji bagian antarmuka: dialog pimpinan, editor paket, tabel pengguna, audit, panel fase, pembatalan OPD. Memeriksa hasilnya di basis data."""
import asyncio
from common import BASE, ROOT, SHOTS, launch, login, q
from playwright.async_api import async_playwright

async def main():
    async with async_playwright() as p:
        b = await launch(p)
        out = {}

        # Pimpinan: teguran lewat InquiryDialog (ChoiceGroup grid)
        ctx, pg, errs = await login(b, 'pimpinan@spbe.test')
        await pg.goto(BASE+'/permohonan/2'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_role('button', name='Tanya / tegur tim').click()
        await pg.get_by_role('radio', name='Teguran').click()
        await pg.locator('[role=dialog] textarea').fill('Mohon dipercepat.')
        await pg.screenshot(path=SHOTS / 'r-teguran.png')
        await pg.get_by_role('button', name='Kirim', exact=True).click(); await pg.wait_for_timeout(1000)
        out['teguran'] = q("select kind,message from inquiries order by id desc limit 1")
        for t in ['Tahap', 'Kartu dengan OPD', 'Peta alur', 'Riwayat', 'Pimpinan']:
            await pg.get_by_role('tab', name=t).first.click(); await pg.wait_for_timeout(250)
        await pg.screenshot(path=SHOTS / 'r-pimpinan-tab.png')
        out['pimpinan errs'] = errs[:3]; await ctx.close()

        # Admin tim IDS: editor paket (CardsTab/CardEditor/ItemsTab/TemplatesTab)
        ctx, pg, errs = await login(b, 'ids@spbe.test')
        await pg.goto(BASE+'/paket/2'); await pg.wait_for_load_state('networkidle')
        before = q("select count(*) from cards where package_id=2")[0][0]
        await pg.get_by_role('button', name='Kartu', exact=True).click()
        await pg.get_by_role('button', name='Ya / tidak').first.click()
        await pg.screenshot(path=SHOTS / 'r-paket-kartu.png')
        await pg.get_by_role('tab', name='Item pilihan OPD').click(); await pg.wait_for_timeout(200)
        await pg.get_by_role('tab', name='Template dokumen').click(); await pg.wait_for_timeout(200)
        await pg.get_by_role('button', name='Unggah template').click(); await pg.wait_for_timeout(200)
        await pg.screenshot(path=SHOTS / 'r-paket-template.png')
        await pg.get_by_role('button', name='Batal').click()
        await pg.get_by_role('button', name='Simpan paket').click(); await pg.wait_for_timeout(1000)
        out['kartu paket'] = (before, q("select count(*) from cards where package_id=2")[0][0])
        out['ids errs'] = errs[:3]; await ctx.close()

        # Superadmin: DataTable pengguna + FormDialog, audit + Pagination
        ctx, pg, errs = await login(b, 'superadmin@spbe.test')
        await pg.goto(BASE+'/admin/pengguna'); await pg.wait_for_load_state('networkidle')
        await pg.fill('input[placeholder="Cari nama atau email"]', 'uji'); await pg.keyboard.press('Enter'); await pg.wait_for_timeout(800)
        out['baris pengguna'] = await pg.locator('tbody tr').count()
        await pg.get_by_role('button', name='Ubah akun').first.click()
        await pg.locator('[role=dialog] input').nth(2).fill('Ketua Sub Tim Uji')
        await pg.get_by_role('button', name='Simpan').click(); await pg.wait_for_timeout(800)
        out['jabatan'] = q("select title from users where title='Ketua Sub Tim Uji'")
        await pg.goto(BASE+'/admin/audit'); await pg.wait_for_load_state('networkidle')
        out['tombol halaman'] = await pg.locator('button:has-text("›")').count()
        await pg.screenshot(path=SHOTS / 'r-audit.png')
        out['super errs'] = errs[:3]; await ctx.close()

        # Admin web: panel fase membaca inventoryStatuses dari config
        ctx, pg, errs = await login(b, 'adminweb@spbe.test')
        await pg.goto(BASE+'/penyusun/1/versi/1'); await pg.wait_for_load_state('networkidle')
        await pg.get_by_text('Pengaturan fase').first.click() if await pg.get_by_text('Pengaturan fase').count() else None
        await pg.locator('text=Fase 1').first.click(); await pg.wait_for_timeout(400)
        out['opsi inventaris'] = await pg.locator('select:near(:text("Aksi otomatis ke Inventaris SPBE")) option').all_inner_texts()
        await pg.screenshot(path=SHOTS / 'r-panel-fase.png')
        out['web errs'] = errs[:3]; await ctx.close()

        # OPD: batalkan permohonan lewat CancelDialog
        ctx, pg, errs = await login(b, 'opd.bkd@spbe.test')
        await pg.goto(BASE+'/permohonan/1'); await pg.wait_for_load_state('networkidle')
        await pg.screenshot(path=SHOTS / 'r-opd-detail.png', full_page=True)
        await pg.get_by_role('button', name='Hentikan permohonan').click()
        await pg.locator('[role=dialog] textarea').fill('Salah layanan.')
        await pg.get_by_role('button', name='Batalkan permohonan').click(); await pg.wait_for_timeout(1000)
        out['status 1'] = q("select status from service_requests where id=1")
        out['opd errs'] = errs[:3]; await ctx.close()
        await b.close()
        for k, v in out.items(): print(k, '=>', v)
        assert out['teguran'] == [('teguran', 'Mohon dipercepat.')]
        assert out['kartu paket'][1] == out['kartu paket'][0] + 1
        assert out['jabatan'] and out['tombol halaman'] >= 1
        assert out['opsi inventaris'][1:] == ['Pengembangan', 'Aktif']
        assert out['status 1'] == [('dibatalkan',)]
        assert not any(v for k, v in out.items() if k.endswith('errs')), 'ada galat konsol'
        print('LULUS')
asyncio.run(main())
