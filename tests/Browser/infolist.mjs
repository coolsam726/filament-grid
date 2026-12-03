// Usage: node infolist.mjs   -> screenshots the order view page (read-only lines grid) and the Orders list top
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

const metrics = () => page.evaluate(() => {
  const root = document.querySelector('.fg-root')
  const frame = root.querySelector('.fg-frame')
  const cs = (el, props) => Object.fromEntries(props.map((p) => [p, getComputedStyle(el)[p]]))
  const th = root.querySelector('thead th')
  const td = root.querySelector('.fg-row .fg-cell')
  return {
    rootClass: root.className,
    frame: cs(frame, ['borderTopWidth', 'borderTopColor', 'borderRadius', 'boxShadow', 'backgroundColor']),
    th: cs(th, ['height', 'fontWeight', 'fontSize', 'backgroundColor', 'borderBottomColor', 'color']),
    td: cs(td, ['height', 'fontSize', 'fontFamily', 'borderTopColor', 'paddingLeft']),
    frameWidth: frame.getBoundingClientRect().width,
  }
})

// Orders list
await page.goto(`${base}/admin/orders`)
await page.waitForSelector('.fg-row', { timeout: 15000 }).catch(() => {})
await page.waitForTimeout(600)
console.log('LIST', JSON.stringify(await metrics(), null, 1))
await page.mouse.move(0, 0)
await page.screenshot({ path: `${out}/orders-readonly-top.png`, clip: { x: 240, y: 0, width: 1200, height: 460 } })

// Order view with lines
await page.goto(`${base}/admin/orders/1`)
await page.waitForSelector('.fg-row', { timeout: 15000 })
await page.waitForTimeout(600)
await page.mouse.move(0, 0)
console.log('ENTRY', JSON.stringify(await metrics(), null, 1))
await page.screenshot({ path: `${out}/infolist-grid.png` })
const box = await page.locator('.fg-entry').boundingBox()
const label = 56
await page.screenshot({ path: `${out}/infolist-grid-top.png`, clip: { x: Math.max(0, box.x - 24), y: Math.max(0, box.y - label), width: box.width + 48, height: box.height + label + 24 } })

// Read-only guarantees
const root = page.locator('.fg-entry')
console.log('rows:', await root.locator('.fg-row').count())
console.log('inputs/selects/textarea:', await root.locator('input, select, textarea').count())
console.log('add-line:', await root.locator('.fg-add-line-row, .fg-add-line-row *').count())
console.log('delete:', await root.locator('.fg-row-delete').count())
console.log('handles:', await root.locator('.fg-handle').count())
console.log('check cells:', await root.locator('.fg-check-cell').count())
console.log('toolbar:', await root.locator('.fg-toolbar, .fg-pager').count())
await root.locator('.fg-row .fg-cell').first().click()
await root.locator('.fg-row .fg-cell').nth(2).dblclick()
await page.waitForTimeout(300)
console.log('after click -> editors:', await root.locator('.fg-editor, input, select, textarea').count(), 'editing rows:', await root.locator('.fg-row-editing').count())

console.log(errors.join('\n') || 'no console errors')
await browser.close()
