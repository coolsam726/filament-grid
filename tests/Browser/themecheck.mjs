// Usage: node themecheck.mjs "Neo Brutalist" neo   -> screenshots the order view lines grid + Orders list under that chrome theme
// Pass label "-" to leave the current theme untouched.
import { chromium } from 'playwright'
import { homedir } from 'node:os'

const [label = 'Neo Brutalist', slug = 'neo'] = process.argv.slice(2)
const base = 'http://localhost:8000'
const out = `${import.meta.dirname}/screenshots`
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)
console.log('current theme:', await page.evaluate(() => document.body.dataset.fiChromeTheme))
if (label !== '-') {
  await page.locator('.fi-chrome-theme-switcher-trigger').first().click()
  await page.getByText(label, { exact: true }).first().click()
  await page.getByRole('button', { name: 'Apply' }).click()
  await page.waitForTimeout(1500)
  await page.reload()
}
console.log('theme:', await page.evaluate(() => document.body.dataset.fiChromeTheme))
await page.goto(`${base}/admin/orders/1`)
await page.waitForSelector('.fg-row', { timeout: 15000 })
await page.waitForTimeout(600)
await page.mouse.move(0, 0)
const box = await page.locator('.fg-entry').boundingBox()
await page.screenshot({ path: `${out}/infolist-grid-${slug}.png`, clip: { x: 0, y: Math.max(0, box.y - 120), width: 1440, height: box.height + 200 } })
await page.goto(`${base}/admin/orders`)
await page.waitForSelector('.fg-row', { timeout: 15000 })
await page.waitForTimeout(600)
await page.mouse.move(0, 0)
await page.screenshot({ path: `${out}/orders-readonly-${slug}.png`, clip: { x: 0, y: 100, width: 1440, height: 420 } })
await browser.close()
