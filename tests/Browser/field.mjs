import { chromium } from 'playwright'
import { homedir } from 'node:os'
import { execSync } from 'node:child_process'

const demo = '/home/smaosa/Projects/filament-chrome-demo'
const tinker = (code) => execSync(`php artisan tinker --execute '${code}'`, { cwd: demo }).toString().trim()
const orderId = tinker('echo App\\Models\\Order::has("lines")->orderBy("id")->value("id");')

const base = 'http://localhost:8000'
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
const errors = []
page.on('console', (m) => { if (m.type() === 'error') errors.push(`[console] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))
const log = (...a) => console.log(...a)
const settle = (ms = 500) => page.waitForTimeout(ms)
const field = page.locator('.fg-field')
const rows = () => field.locator('tr.fg-row')
const lines = () => tinker(`echo App\\Models\\OrderLine::where("order_id", ${orderId})->orderBy("sort")->get(["description","quantity","sort"])->map(fn($l)=>$l->description."x".(float)$l->quantity)->implode(" | ");`)

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

log('DB before:', lines())
await page.goto(`${base}/admin/orders/${orderId}/edit`)
await page.waitForSelector('.fg-field tr.fg-row')
await settle()
log('1. lines rendered:', await rows().count(), '| footer:', (await field.locator('tfoot').innerText()).replace(/\s+/g, ' ').trim())
await page.screenshot({ path: `${import.meta.dirname}/screenshots/field.png`, fullPage: true })

// 2. Edit quantity of line 1, Tab out
await rows().nth(0).locator('td[data-fg-cell="quantity"]').click()
await settle(200)
await page.keyboard.press('Control+A')
await page.keyboard.type('10')
await page.keyboard.press('Enter')
await settle(900)
log('2. line 1 subtotal:', (await rows().nth(0).locator('td[data-fg-cell="subtotal"]').innerText()).trim(), '| editing:', await page.locator('.fg-field tr.fg-row-editing [data-fg-editor]').evaluateAll((els) => els.length))
await page.keyboard.press('Escape')

// 3. Add a line with product autocomplete
await field.locator('.fg-add-line-row button').click()
await settle(200)
await page.keyboard.type('a')
await settle(700)
const options = await page.locator('.fg-ac-item').allInnerTexts()
log('3. product options:', options.slice(0, 4))
await page.keyboard.press('Tab')
await settle(500)
await page.keyboard.type('Grid demo line')
await page.keyboard.press('Tab')
await page.keyboard.press('Control+A')
await page.keyboard.type('2')
await page.keyboard.press('Tab')
await page.keyboard.press('Control+A')
await page.keyboard.type('15')
await page.screenshot({ path: `${import.meta.dirname}/screenshots/field-new.png`, fullPage: true })
await page.mouse.click(1300, 80)
await settle(900)
log('   rows now:', await rows().count(), '| new line subtotal:', (await rows().last().locator('td[data-fg-cell="subtotal"]').innerText()).trim())

// 4. Drag last line to top
const rowH = (await rows().nth(0).boundingBox()).height
const last = await rows().count()
const h = await rows().nth(last - 1).locator('.fg-handle').boundingBox()
await page.mouse.move(h.x + h.width / 2, h.y + h.height / 2)
await page.mouse.down()
for (let i = 1; i <= 15; i++) {
  await page.mouse.move(h.x + h.width / 2, h.y + h.height / 2 - (rowH * (last - 1) + rowH / 2) * i / 15)
  await page.waitForTimeout(16)
}
await page.mouse.up()
await settle(400)
log('4. first line after drag:', (await rows().nth(0).locator('td[data-fg-cell="description"]').innerText()).trim())

// 5. Delete second line
await rows().nth(1).hover()
await rows().nth(1).locator('.fg-row-delete').click()
await settle(300)
log('5. rows after delete:', await rows().count())

// 6. Save the form
await page.getByRole('button', { name: /^Save changes$/ }).click()
await settle(2000)
log('6. DB after save:', lines())
log('   rows after save:', await rows().count(), '| keys:', await rows().evaluateAll((els) => els.map((e) => e.dataset.fgRow).join(',')))

// 7. Validation on save: blank description
await rows().nth(0).locator('td[data-fg-cell="description"]').click()
await settle(200)
await page.keyboard.press('Control+A')
await page.keyboard.press('Backspace')
await page.getByRole('button', { name: /^Save changes$/ }).click()
await settle(1500)
log('7. field error:', (await page.locator('[class*=error-message]').allInnerTexts()).join(' | ') || 'none', '| DB:', lines())
await page.screenshot({ path: `${import.meta.dirname}/screenshots/field-error.png`, fullPage: true })

log(errors.join('\n') || 'no console errors')
await browser.close()
