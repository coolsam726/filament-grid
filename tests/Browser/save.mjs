// Ctrl+S, autosave and the infolist grid, against the demo app (restore data afterwards with restore.php).
// `node save.mjs infolist` only takes the infolist screenshot (run it after restoring).
import { chromium } from 'playwright'
import { homedir } from 'node:os'
import { execSync } from 'node:child_process'

const demo = '/home/smaosa/Projects/filament-chrome-demo'
const tinker = (code) => execSync(`php artisan tinker --execute '${code}'`, { cwd: demo }).toString().trim()
const lines = (id) => tinker(`echo App\\Models\\OrderLine::where("order_id", ${id})->orderBy("sort")->get()->map(fn($l)=>$l->description."x".(float)$l->quantity)->implode(" | ");`)
const orderId = 1

const base = 'http://localhost:8000'
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
const errors = []
page.on('console', (m) => { if (m.type() === 'error') errors.push(`[console] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))
page.on('response', (r) => { if (r.status() === 404) errors.push(`[404] ${r.url()}`) })
page.on('dialog', (d) => { errors.push(`[dialog] ${d.message()}`); d.dismiss() })
const log = (...a) => console.log(...a)
const settle = (ms = 500) => page.waitForTimeout(ms)
const field = page.locator('.fg-field')
const rows = () => field.locator('tr.fg-row')
const gridState = () => page.evaluate(() => {
  const el = document.querySelector('[data-fg-grid]')
  return JSON.stringify(Object.values(Alpine.$data(el).state || {}).map((l) => `${l.description}x${l.quantity}`))
})
const editing = () => page.locator('.fg-field tr.fg-row-editing').count()

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

const open = async () => {
  await page.goto(`${base}/admin/orders/${orderId}/edit`)
  await page.waitForSelector('.fg-field tr.fg-row')
  await settle()
  // Record whether the shortcut was default-prevented (= no browser "Save page" dialog).
  await page.evaluate(() => {
    window.__prevented = []
    document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key === 's') window.__prevented.push(e.defaultPrevented) }, true)
  })
}

if (process.argv[2] !== 'infolist') {
log('DB before:', lines(orderId))

// 1. Ctrl+S on a normal row edit: commits that row and saves the record.
await open()
await rows().nth(0).locator('td[data-fg-cell="description"]').click()
await settle(200)
await page.keyboard.press('End')
await page.keyboard.type(' CS')
await page.keyboard.press('Control+s')
await settle(1500)
log('1. editing after Ctrl+S:', await editing(), '| default prevented:', await page.evaluate(() => window.__prevented), '| notification:', (await page.locator('.fi-no-notification').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ')))
log('1. DB after Ctrl+S:', lines(orderId))

// 2. Ctrl+S with no row edit saves the record too (quantity edited elsewhere is not pending, so use the order number).
await page.reload()
await page.waitForSelector('.fg-field tr.fg-row')
log('1b. survives reload:', (await rows().nth(0).locator('td[data-fg-cell="description"]').innerText()).trim())

// 3. Autosave on the GridField: row commits into form state only.
await open()
await rows().nth(1).locator('td[data-fg-cell="quantity"]').click()
await settle(200)
await page.keyboard.press('Control+A')
await page.keyboard.type('7')
log('3. state right after typing:', await gridState())
await settle(400)
log('3. state at 400ms (debounce 800):', await gridState())
await settle(1200)
log('3. state after debounce:', await gridState(), '| still editing:', await editing(), '| DB (parent not saved):', lines(orderId))
await page.screenshot({ path: `${import.meta.dirname}/screenshots/autosave-field.png`, fullPage: true })

// 4. Escape during the debounce discards and never saves.
await rows().nth(2).locator('td[data-fg-cell="quantity"]').click()
await settle(200)
await page.keyboard.press('Control+A')
await page.keyboard.type('99')
await settle(300)
await page.keyboard.press('Escape')
await settle(1800)
log('4. state after Escape + wait:', await gridState(), '| editing:', await editing())

// 5. Ctrl+S saves the record afterwards (row 2 qty 7 from autosave becomes persistent).
await page.keyboard.press('Control+s')
await settle(1500)
log('5. DB after Ctrl+S (no row edit):', lines(orderId), '| notification:', (await page.locator('.fi-no-notification').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ')))

// 6. Ctrl+S twice quickly: one save.
await page.evaluate(() => { window.__submits = 0; document.querySelector('.fg-field').closest('form').addEventListener('submit', () => window.__submits++) })
await page.keyboard.press('Control+s')
await page.keyboard.press('Control+s')
await settle(1500)
log('6. form submits for two Ctrl+S:', await page.evaluate(() => window.__submits))

}

// 7. Infolist
await page.goto(`${base}/admin/orders/${orderId}`)
await page.waitForSelector('.fg-entry tr.fg-row')
await settle(600)
const entry = page.locator('.fg-entry')
log('7. view grid rows:', await entry.locator('tr.fg-row').count(), '| headers:', (await entry.locator('th.fg-th-cell').allInnerTexts()).join(','), '| footer:', (await entry.locator('tfoot').innerText()).replace(/\s+/g, ' ').trim())
log('7. cells:', JSON.stringify(await entry.locator('tr.fg-row').first().locator('td.fg-cell').allInnerTexts()))
await entry.locator('tr.fg-row td[data-fg-cell="description"]').first().click()
await settle(300)
log('7. read-only: editors after click:', await page.locator('.fg-entry [data-fg-editor]').count(), '| add-line:', await entry.locator('.fg-add-line-row').count(), '| delete:', await entry.locator('.fg-row-delete').count(), '| handles:', await entry.locator('.fg-handle').count())
await page.screenshot({ path: `${import.meta.dirname}/screenshots/infolist-grid.png`, fullPage: true })

console.log(errors.join('\n') || 'no console errors')
await browser.close()
