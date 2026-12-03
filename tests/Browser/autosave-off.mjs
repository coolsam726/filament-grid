// Autosave is off by default: typing in a cell makes no grid request until the user leaves the cell / Ctrl+S.
import { chromium } from 'playwright'
import { homedir } from 'node:os'

const base = 'http://localhost:8000'
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
const errors = []
page.on('console', (m) => { if (m.type() === 'error') errors.push(`[console] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))
page.on('response', (r) => { if (r.status() === 404) errors.push('[404] ' + r.url()) })
const reqs = []
page.on('request', (r) => { if (r.method() === 'POST' && r.url().includes('livewire')) reqs.push(r.postData() ?? ''); if (process.env.V) console.log('  req', (r.postData() ?? '').slice(0, 0), (JSON.parse(r.postData() || '{}').components ?? []).map((c) => (c.calls ?? []).map((x) => x.method).join()).join(';')) })
const grid = (n = 0) => reqs.slice(n).filter((b) => /validateRow|saveRow|callGrid|commit/.test(b)).length

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)
await page.goto(`${base}/admin/orders/1/edit`)
await page.waitForSelector('.fg-field tr.fg-row')
await page.waitForTimeout(800)

console.log('features.autosave:', await page.evaluate(() => Alpine.$data(document.querySelector('[data-fg-grid]')).f.autosave))

const cell = page.locator('.fg-field tr.fg-row').nth(0).locator('td[data-fg-cell="description"]')
await cell.click()
await page.waitForTimeout(300)
await page.keyboard.press('End')
const before = reqs.length
for (const ch of 'abcde') { await page.keyboard.type(ch); await page.waitForTimeout(600) }
await page.waitForTimeout(1500)
console.log('livewire requests while typing/idle in cell:', reqs.length - before, '| grid calls:', grid(before), '| still editing:', await page.locator('.fg-field tr.fg-row-editing').count())

const mid = reqs.length
await page.locator('h1, .fi-header-heading').first().click()
await page.waitForTimeout(1500)
console.log('after click outside -> grid calls:', grid(mid), '| editing:', await page.locator('.fg-field tr.fg-row-editing').count())

await cell.click()
await page.waitForTimeout(300)
await page.keyboard.press('End')
await page.keyboard.type('Z')
await page.waitForTimeout(300)
const mid2 = reqs.length
await page.keyboard.press('Control+s')
await page.waitForTimeout(2000)
console.log('after Ctrl+S -> requests:', reqs.length - mid2, '| grid calls:', grid(mid2), '| notification:', (await page.locator('.fi-no-notification').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ')))
console.log(errors.join('\n') || 'no console errors')
await browser.close()
