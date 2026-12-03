import { chromium } from 'playwright'
import { homedir } from 'node:os'

const base = 'http://localhost:8000'
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
page.on('console', (m) => { if (m.type() === 'error' || m.type() === 'warning') errors.push(`[${m.type()}] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

await page.goto(`${base}/admin/orders`)
await page.waitForSelector('.fg-row', { timeout: 15000 }).catch(() => {})
await page.waitForTimeout(500)
await page.screenshot({ path: `${import.meta.dirname}/screenshots/orders.png` })
console.log('rows:', await page.locator('.fg-row').count())
console.log(errors.join('\n') || 'no console errors')
await browser.close()
