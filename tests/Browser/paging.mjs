import { chromium } from 'playwright'
import { homedir } from 'node:os'

const base = 'http://localhost:8000'
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
page.on('console', (m) => { if (m.type() === 'error' || m.type() === 'warning') errors.push(`[${m.type()}] ${m.text()} ${m.location().url}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

const state = async (label) => {
  await page.waitForSelector('.fg-row', { timeout: 15000 })
  await page.waitForTimeout(800)
  console.log(label, {
    rows: await page.locator('.fg-row').count(),
    range: (await page.locator('[data-fg-pager-range]').innerText()).trim(),
    size: await page.locator('[data-fg-pager-size]').inputValue(),
    options: await page.locator('[data-fg-pager-size] option').allInnerTexts(),
    stored: await page.evaluate(() => Object.fromEntries(Object.entries(localStorage).filter(([k]) => k.startsWith('filament-grid:')))),
  })
}

await page.goto(`${base}/admin/orders`)
await page.evaluate(() => Object.keys(localStorage).filter((k) => k.startsWith('filament-grid:')).forEach((k) => localStorage.removeItem(k)))
await page.reload()
await state('1 clean')
await page.selectOption('[data-fg-pager-size]', '15')
await page.waitForTimeout(1000)
await state('2 picked 15')
await page.reload()
await state('3 reload')
await page.selectOption('[data-fg-pager-size]', '20')
await page.waitForTimeout(1000)
await state('4 picked 20')
await page.reload()
await state('4b reload')
await page.click('[data-fg-pager-range]')
await page.fill('[data-fg-pager-input]', '1-7')
await page.keyboard.press('Enter')
await state('5 typed 1-7')
await page.reload()
await state('5b reload (still 20)')
await page.click('[data-fg-pager-range]')
await page.fill('[data-fg-pager-input]', '1-10')
await page.keyboard.press('Enter')
await state('6 typed 1-10')
await page.reload()
await state('6b reload (10)')
console.log(errors.join('\n') || 'no console errors')
await browser.close()
