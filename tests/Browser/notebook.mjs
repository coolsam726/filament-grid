// Usage: node notebook.mjs  -> screenshots the Odoo-style notebook on the order view and edit pages and checks behaviour
import { chromium } from 'playwright'
import { homedir } from 'node:os'

const base = 'http://localhost:8000'
const out = `${import.meta.dirname}/screenshots`
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
page.on('response', (r) => { if (r.status() >= 400) errors.push(`[http ${r.status()}] ${r.url()}`) })
page.on('console', (m) => { if (m.type() === 'error' || m.type() === 'warning') errors.push(`[${m.type()}] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

const shotNotebook = async (name) => {
  await page.mouse.move(0, 0)
  const box = await page.locator('.fg-notebook').boundingBox()
  await page.screenshot({ path: `${out}/${name}.png`, clip: { x: Math.max(0, box.x - 24), y: Math.max(0, box.y - 24), width: box.width + 48, height: box.height + 48 } })
}
const info = (sel) => page.evaluate((s) => {
  const nb = document.querySelector(s)
  const cs = (el, props) => Object.fromEntries(props.map((p) => [p, getComputedStyle(el)[p]]))
  const tab = nb.querySelector('.fg-notebook-tab')
  const frame = nb.querySelector('.fg-frame')
  return {
    tabs: [...nb.querySelectorAll('[role=tab]')].map((t) => `${t.textContent.trim()}:${t.getAttribute('aria-selected')}`),
    tab: cs(tab, ['borderBottomWidth', 'borderBottomColor', 'fontWeight', 'backgroundColor', 'color']),
    frame: cs(frame, ['borderTopWidth', 'boxShadow', 'borderRadius']),
    frameClass: frame.className,
    summary: nb.querySelectorAll('.fg-summary, .fg-toolbar, .fg-pager').length,
    text3records: /\d+ records?/.test(nb.innerText),
  }
}, sel)

// ---- View page
await page.goto(`${base}/admin/orders/1`)
await page.waitForSelector('.fg-row', { timeout: 15000 })
await page.waitForTimeout(600)
console.log('VIEW', JSON.stringify(await info('.fg-notebook'), null, 1))
await shotNotebook('infolist-grid-top')
const root = page.locator('.fg-entry')
await root.locator('.fg-row .fg-cell').first().click()
await root.locator('.fg-row .fg-cell').nth(2).dblclick()
await page.waitForTimeout(300)
console.log('view: rows', await root.locator('.fg-row').count(), '| editors after click:', await root.locator('.fg-editor, input, select, textarea').count(), '| add-line:', await root.locator('.fg-add-line-row').count(), '| delete:', await root.locator('.fg-row-delete').count(), '| handles:', await root.locator('.fg-handle').count(), '| check:', await root.locator('.fg-check-cell').count())
await page.screenshot({ path: `${out}/infolist-grid.png` })

// ---- Edit page
await page.goto(`${base}/admin/orders/1/edit`)
await page.waitForSelector('.fg-field .fg-row', { timeout: 15000 })
await page.waitForTimeout(600)
console.log('EDIT', JSON.stringify(await info('.fg-notebook'), null, 1))
await shotNotebook('form-grid-tabs')
const field = page.locator('.fg-field')
const rowsBefore = await field.locator('tr.fg-row').count()
console.log('add-line link:', await field.locator('.fg-add-line-row .fg-link').count(), 'text:', await field.locator('.fg-add-line-row .fg-link').first().innerText())

// Tab between cells in an edited row
await field.locator('tr.fg-row').first().locator('td[data-fg-cell="description"]').click()
await page.waitForTimeout(250)
const activeCell = () => page.evaluate(() => document.activeElement?.closest('[data-fg-cell]')?.dataset.fgCell ?? document.activeElement?.tagName)
const seq = [await activeCell()]
for (let i = 0; i < 2; i++) { await page.keyboard.press('Tab'); await page.waitForTimeout(250); seq.push(await activeCell()) }
await page.keyboard.press('Shift+Tab'); await page.waitForTimeout(250); seq.push(await activeCell())
console.log('tab sequence:', seq.join(' -> '))
await page.keyboard.press('Escape')

await field.locator('.fg-add-line-row .fg-link').first().click()
await page.waitForTimeout(500)
console.log('rows after add:', rowsBefore, '->', await field.locator('tr.fg-row').count())
await page.screenshot({ path: `${out}/form-grid-tabs-full.png` })

console.log(errors.join('\n') || 'no console errors')
await browser.close()
