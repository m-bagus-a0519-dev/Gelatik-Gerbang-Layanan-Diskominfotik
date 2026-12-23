"""Uji PWA & tata letak HP (docs/14 §10), viewport 390x844:
- tidak melebar melebihi layar;
- navigasi bawah tampil per peran (OPD, anggota tim, pengawas);
- lembar ajakan pasang muncul lagi setelah muat ulang sesi baru;
- pita pasang tampil di HP non-standalone dan tidak tampil di desktop;
- kartu notifikasi tampil saat izin 'default', pita peringatan tampil saat izin 'denied'.
Hasil: storage/app/browser-shots/pwa_hp.json"""
import asyncio, json
from common import *

MOBILE_VP = {'width': 390, 'height': 844}
DESKTOP_VP = {'width': 1440, 'height': 900}

async def new_ctx(b, vp, notif_perm='default'):
    ctx = await b.new_context(viewport=vp)
    await ctx.add_init_script(f"""
        Object.defineProperty(window, 'Notification', {{
            configurable: true,
            value: class {{
                static get permission() {{ return '{notif_perm}'; }}
                static requestPermission() {{ return Promise.resolve('{notif_perm}'); }}
            }}
        }});
    """)
    pg = await ctx.new_page()
    errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None)
    return ctx, pg, errs

async def login_page(pg, email):
    await pg.goto(BASE + '/login')
    await pg.fill('input[type=email]', email)
    await pg.fill('input[type=password]', 'password')
    await pg.click('button[type=submit]')
    await pg.wait_for_url('**/beranda')
    await pg.wait_for_load_state('networkidle')

async def main():
    checks = []
    async with async_playwright() as p:
        b = await launch(p)

        # 1. Tamu di HP: tidak melebar & lembar ajakan pasang muncul di sesi baru.
        ctx, pg, errs = await new_ctx(b, MOBILE_VP, 'default')
        await pg.goto(BASE + '/')
        await pg.wait_for_load_state('networkidle')
        over = await pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth')
        prompt_visible = await pg.get_by_text('Pasang Gelatik').is_visible()
        checks.append({'case': 'tamu_hp_root', 'ok': over <= 2 and prompt_visible and not errs, 'overflow_px': over, 'prompt_visible': prompt_visible, 'errors': errs[:3]})
        await ctx.close()

        # 2. Sesi baru lagi → lembar ajakan pasang muncul lagi.
        ctx, pg, errs = await new_ctx(b, MOBILE_VP, 'default')
        await pg.goto(BASE + '/')
        await pg.wait_for_load_state('networkidle')
        prompt_again = await pg.get_by_text('Pasang Gelatik').is_visible()
        checks.append({'case': 'tamu_hp_sesi_baru_ajakan_muncul_lagi', 'ok': prompt_again and not errs, 'prompt_visible': prompt_again, 'errors': errs[:3]})
        await ctx.close()

        # 3. Peran di HP (izin default): navigasi bawah, pita pasang, kartu notifikasi, tanpa overflow.
        for email in ('opd.bkd@spbe.test', 'uji.beban@spbe.test', 'kabid.tik@spbe.test'):
            ctx, pg, errs = await new_ctx(b, MOBILE_VP, 'default')
            await login_page(pg, email)
            over = await pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth')
            has_nav = await pg.locator('[data-mobile-bottom-nav]').is_visible()
            has_banner = await pg.locator('[data-pwa-install-banner]').is_visible()
            has_notif_card = await pg.locator('[data-notif-prompt-card]').is_visible()
            checks.append({
                'case': f'hp_default_{email.split("@")[0]}',
                'ok': over <= 2 and has_nav and has_banner and has_notif_card and not errs,
                'overflow_px': over, 'nav': has_nav, 'banner': has_banner, 'notif_card': has_notif_card, 'errors': errs[:3],
            })
            await ctx.close()

        # 4. Izin notifikasi 'denied' di HP → pita peringatan tampil.
        ctx, pg, errs = await new_ctx(b, MOBILE_VP, 'denied')
        await login_page(pg, 'opd.bkd@spbe.test')
        has_blocked = await pg.locator('[data-notif-blocked-banner]').is_visible()
        checks.append({'case': 'hp_denied_pita_peringatan', 'ok': has_blocked and not errs, 'blocked_banner': has_blocked, 'errors': errs[:3]})
        await ctx.close()

        # 5. Desktop (1440x900) → pita pasang HP dan navigasi bawah tidak tampil.
        ctx, pg, errs = await new_ctx(b, DESKTOP_VP, 'default')
        await login_page(pg, 'opd.bkd@spbe.test')
        banner_desktop = await pg.locator('[data-pwa-install-banner]').is_visible()
        nav_desktop = await pg.locator('[data-mobile-bottom-nav]').is_visible()
        checks.append({'case': 'desktop_tanpa_pita_pasang_dan_nav_bawah', 'ok': (not banner_desktop) and (not nav_desktop) and not errs, 'banner': banner_desktop, 'nav': nav_desktop, 'errors': errs[:3]})
        await ctx.close()

        await b.close()

    (SHOTS / 'pwa_hp.json').write_text(json.dumps(checks, ensure_ascii=False, indent=1))
    bad = [c for c in checks if not c['ok']]
    print(f'{len(checks)} pemeriksaan PWA HP, {len(bad)} bermasalah')
    for c in bad:
        print(c)

asyncio.run(main())
