// Usage: node theme.mjs "Neo Brutalist" neo   -> screenshots orders + invoices under that chrome theme
import { chromium } from 'playwright'
import { homedir } from 'node:os'

const [label = 'Neo Brutalist', slug = 'neo'] = process.argv.slice(2)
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

await page.locator('.fi-chrome-theme-switcher-trigger').first().click()
await page.getByText(label, { exact: true }).first().click()
await page.getByRole('button', { name: 'Apply' }).click()
await page.waitForTimeout(1500)
await page.reload()
console.log('theme:', await page.evaluate(() => document.body.dataset.fiChromeTheme))

await page.goto(`${base}/admin/orders`)
await page.waitForSelector('.fg-row', { timeout: 15000 }).catch(() => {})
await page.waitForTimeout(600)
// The demo may have `->editable(false)` (New hidden); force it visible so its styling can be compared.
await page.evaluate(() => document.querySelectorAll('.fg-btn-primary').forEach((b) => { if (b.style.display === 'none') b.style.display = '' }))
// select the first two rows so checked state is visible
const boxes = page.locator('.fg-row .fi-checkbox-input')
if (await boxes.count() > 1) { await boxes.nth(0).click(); await boxes.nth(1).click() }
await page.screenshot({ path: `${out}/orders-${slug}.png` })
await page.screenshot({ path: `${out}/orders-${slug}-top.png`, clip: { x: 240, y: 0, width: 1200, height: 420 } })

const metrics = await page.evaluate(() => {
  const pick = (sel) => {
    const el = document.querySelector(sel)
    if (!el) return null
    const s = getComputedStyle(el)
    return { border: `${s.borderTopWidth} ${s.borderTopStyle} ${s.borderTopColor}`, radius: s.borderTopLeftRadius, bg: s.backgroundColor, shadow: s.boxShadow }
  }
  return { primary: pick('.fg-btn-primary'), search: pick('.fg-search'), checkbox: pick('.fg-row .fi-checkbox-input'), pager: pick('.fg-pager-buttons') }
})
console.log(JSON.stringify(metrics, null, 1))

await page.goto(`${base}/admin/invoices`)
await page.waitForTimeout(1200)
await page.screenshot({ path: `${out}/invoices-${slug}.png` })
console.log(errors.join('\n') || 'no console errors')
await browser.close()
