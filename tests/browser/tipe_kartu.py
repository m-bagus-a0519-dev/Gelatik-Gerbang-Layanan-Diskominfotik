"""Uji jenis kartu baru (tanggal, angka, pilih beberapa, tautan).

OPD mengisi formulir pengajuan layanan INS (kartu "Laporan insiden"), lalu nilai yang tersimpan di basis data
diperiksa dan tampil di halaman permohonan. Admin web memeriksa editor paket dan pratinjau kartu.
Jalankan dengan server uji dan basis data uji terpisah (jangan basis data lokal Anda):
  DB_DATABASE=<path>/storage/app/browser-test.sqlite php artisan serve --port=8123
  PORTAL_DB=<path>/storage/app/browser-test.sqlite PORTAL_URL=http://127.0.0.1:8123 python tipe_kartu.py
Basis data uji dibuat dengan: DB_DATABASE=<path> php artisan migrate:fresh --seed --force
"""
import asyncio, json
from common import BASE, SHOTS, launch, login, q
from playwright.async_api import async_playwright

ISI_TANGGAL = '2026-12-10'
ISI_SISTEM = ['Portal SPBE', 'Aplikasi OPD']
ISI_TAUTAN = 'https://contoh.go.id/laporan'


def kolom(pg, label):
    """Kotak isian kartu yang memuat teks label (setiap isian punya satu label)."""
    return pg.locator('div.space-y-1\\.5', has_text=label).first


async def isi_formulir_opd(pg):
    await pg.goto(BASE + '/layanan/INS/ajukan'); await pg.wait_for_load_state('networkidle')
    # Tahap B: judul dan kartu ada di langkah pertama yang sama.
    await pg.locator('input').first.fill('Uji jenis kartu baru')
    await kolom(pg, 'Tanggal kejadian').locator('input').fill(ISI_TANGGAL)
    await kolom(pg, 'Perkiraan sistem terdampak').locator('input').fill('5')
    for sistem in ISI_SISTEM:
        await pg.get_by_role('checkbox', name=sistem).click()
    await kolom(pg, 'Tautan laporan awal').locator('input').fill(ISI_TAUTAN)
    await pg.get_by_role('radio', name='Defacement').click()
    await kolom(pg, 'Kronologi singkat').locator('textarea').fill('Tampilan situs berubah.')
    await pg.screenshot(path=str(SHOTS / 'formulir-opd-kartu-baru.png'), full_page=True)
    await pg.get_by_role('button', name='Lanjut').click()
    await pg.wait_for_load_state('networkidle')
    await pg.get_by_role('button', name='Kirim permohonan').click()
    await pg.wait_for_url('**/permohonan/**')
    await pg.wait_for_load_state('networkidle')


def periksa_tersimpan():
    rows = q("select responses from card_instances where title = 'Laporan insiden' order by id desc limit 1")
    assert rows, 'kartu Laporan insiden tidak tersimpan'
    data = json.loads(rows[0][0])
    assert data['tanggal'] == ISI_TANGGAL, data
    assert data['jumlah'] == 5, data
    assert data['sistem'] == ISI_SISTEM, data
    assert data['laporan_awal'] == ISI_TAUTAN, data
    return data


async def periksa_permohonan(pg):
    for teks in ['10 Des 2026', 'Portal SPBE', 'Aplikasi OPD', '5 sistem', ISI_TAUTAN]:
        await pg.get_by_text(teks, exact=False).first.wait_for(state='visible', timeout=5000)
    await pg.screenshot(path=str(SHOTS / 'permohonan-kartu-baru.png'), full_page=True)


async def periksa_editor(b):
    ctx, pg, errs = await login(b, 'adminweb@spbe.test')
    pkg = q("select package_id from cards where title = 'Laporan insiden' limit 1")[0][0]
    await pg.goto(f"{BASE}/paket/{pkg}"); await pg.wait_for_load_state('networkidle')
    await pg.get_by_role('button', name='Laporan insiden').first.click()
    await pg.screenshot(path=str(SHOTS / 'editor-paket-kartu-baru.png'), full_page=True)
    await pg.get_by_role('radio', name='Sudah dikirim').click()
    await pg.screenshot(path=str(SHOTS / 'pratinjau-kartu-baru.png'), full_page=True)
    assert not errs, errs
    await ctx.close()


async def main():
    async with async_playwright() as p:
        b = await launch(p)
        ctx, pg, errs = await login(b, 'opd.bkd@spbe.test')
        await isi_formulir_opd(pg)
        periksa_tersimpan()
        await periksa_permohonan(pg)
        assert not errs, errs
        await ctx.close()
        await periksa_editor(b)
        await b.close()
        print('tipe_kartu: OK')


if __name__ == '__main__':
    asyncio.run(main())
