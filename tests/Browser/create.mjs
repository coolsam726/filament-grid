import { chromium } from 'playwright'
import { homedir } from 'node:os'
import { execSync } from 'node:child_process'

const demo = '/home/smaosa/Projects/filament-chrome-demo'
const tinker = (code) => execSync(`php artisan tinker --execute '${code}'`, { cwd: demo }).toString().trim()
const base = 'http://localhost:8000'
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
const errors = []
page.on('console', (m) => { if (m.type() === 'error') errors.push(`[console] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.stack}`))
const settle = (ms = 500) => page.waitForTimeout(ms)

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

await page.goto(`${base}/admin/orders/create`)
await page.waitForSelector('.fg-field')
await settle()
console.log('filler rows:', await page.locator('.fg-field tr.fg-filler-row').count(), '| data rows:', await page.locator('.fg-field tr.fg-row').count())

await page.getByLabel('Number').fill('ORD-GRID-3')
await page.getByLabel('Total').fill('99')
await page.getByLabel('Status').fill('pending')

await page.locator('.fg-field .fg-add-line-row button').click()
await settle(300)
await page.keyboard.type('Zeta widget')
await settle(800)
console.log('options:', await page.locator('.fg-ac-item').allInnerTexts())
await page.locator('.fg-ac-item', { hasText: 'Create' }).click()
await settle(800)
console.log('picked product:', await page.locator('.fg-field tr.fg-row-editing [data-fg-editor="product"]').inputValue())
await page.keyboard.press('Tab')
await settle(150)
await page.keyboard.type('Created via grid')
await page.keyboard.press('Tab')
await settle(150)
await page.keyboard.press('Control+A')
await page.keyboard.type('3')
await page.keyboard.press('Tab')
await settle(150)
await page.keyboard.press('Control+A')
await page.keyboard.type('7.5')
await page.keyboard.press('Enter')
await settle(900)
console.log('footer:', (await page.locator('.fg-field tfoot').innerText()).replace(/\s+/g, ' ').trim())
await page.keyboard.press('Escape')
await page.screenshot({ path: `${import.meta.dirname}/screenshots/create.png`, fullPage: true })

await page.getByRole('button', { name: /^Create$/ }).click()
await page.waitForURL(/\/orders\/\d+\/edit/, { timeout: 10000 }).catch(() => {})
await settle(1000)
console.log('url:', page.url())
console.log('DB:', tinker('$o = App\\Models\\Order::where("number","ORD-GRID-3")->first(); echo $o ? $o->lines->map(fn($l)=>$l->product->name."/".$l->description."x".(float)$l->quantity."@".$l->unit_price." sort=".$l->sort)->implode(" | ") : "no order";'))
console.log(errors.join('\n') || 'no console errors')
await browser.close()
