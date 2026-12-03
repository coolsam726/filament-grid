// Usage: node gaps.mjs
//
// 1. /admin/orders at ~1100px: drag the Customer header, reload, the order sticks.
// 2. The pinned Number column stays visible when the grid scrolls horizontally.
// 3. Order edit: Order lines and Schedule tabs, and the lines grid has no nested tab strip.
// 4. Order view: Qty 2+ hides the line whose quantity is under 2.
// 5. No new grid console errors. filament-chrome-default.css 404 is pre-existing.
//
// Saves screenshots/column-reorder.png, column-pin.png, notebook-tabs.png.
import { chromium } from 'playwright'
import { homedir } from 'node:os'
import { mkdir } from 'node:fs/promises'

const base = 'http://localhost:8000'
const out = `${import.meta.dirname}/screenshots`
await mkdir(out, { recursive: true })

const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const failures = []
const errors = []
const check = (ok, message) => {
  console.log(`${ok ? 'ok  ' : 'FAIL'} ${message}`)
  if (!ok) failures.push(message)
}

const context = await browser.newContext({ viewport: { width: 1100, height: 800 } })
const page = await context.newPage()

page.on('response', (response) => {
  if (response.status() >= 400 && !response.url().includes('filament-chrome-default.css')) {
    errors.push(`[http ${response.status()}] ${response.url()}`)
  }
})
page.on('console', (message) => {
  const text = message.text()

  if (message.type() !== 'error' && message.type() !== 'warning') return

  // Chrome logs a resource 404 without the URL. The response listener records that URL,
  // and filament-chrome-default.css is a pre-existing miss.
  if (text.includes('filament-chrome-default.css') || text.startsWith('Failed to load resource:')) return

  errors.push(`[${message.type()}] ${text}`)
})
page.on('pageerror', (error) => errors.push(`[pageerror] ${error.message}`))

const headerNames = () => page.locator('thead th[data-fg-column]').evaluateAll((cells) => cells.map((cell) => cell.dataset.fgColumn))

const ready = async () => {
  await page.waitForFunction(() => {
    const root = document.querySelector('.fg-root')

    return root && !root.hasAttribute('data-fg-booting')
  }, { timeout: 15000 })
}

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

await page.goto(`${base}/admin/orders`)
await ready()

const before = await headerNames()
const from = before.indexOf('customer')
const targetName = before[from === before.length - 1 ? from - 1 : from + 1]
const sourceBox = await page.locator('th[data-fg-column="customer"]').boundingBox()
const targetBox = await page.locator(`th[data-fg-column="${targetName}"]`).boundingBox()

await page.mouse.move(sourceBox.x + sourceBox.width / 2, sourceBox.y + sourceBox.height / 2)
await page.mouse.down()
await page.mouse.move(targetBox.x + targetBox.width - 4, targetBox.y + targetBox.height / 2, { steps: 16 })
await page.mouse.up()
await page.waitForTimeout(700)

const moved = await headerNames()
check(moved.join() !== before.join(), `customer moved (${before.join(' ')} -> ${moved.join(' ')})`)
await page.screenshot({ path: `${out}/column-reorder.png` })

await page.reload()
await ready()
const persisted = await headerNames()
check(persisted.join() === moved.join(), `order persisted after reload (${persisted.join(' ')})`)

const scroller = page.locator('.fg-scroll').first()
const numberBefore = await page.locator('th[data-fg-column="number"]').boundingBox()
await scroller.evaluate((element) => {
  element.scrollLeft = element.scrollWidth
})
await page.waitForTimeout(200)
const numberAfter = await page.locator('th[data-fg-column="number"]').boundingBox()
const frame = await scroller.boundingBox()
check(Math.abs(numberAfter.x - numberBefore.x) < 3, `number stays put while scrolling (${numberBefore.x} -> ${numberAfter.x})`)
check(numberAfter.x >= frame.x - 1 && numberAfter.x < frame.x + 90, `number stays inside the frame (${numberAfter.x} vs ${frame.x})`)
await page.screenshot({ path: `${out}/column-pin.png` })

await page.goto(`${base}/admin/orders/1/edit`)
await page.waitForSelector('.fg-field', { timeout: 15000 })
await ready()
const tabs = (await page.locator('[role=tab]').allTextContents()).map((label) => label.trim())
check(tabs.includes('Order lines') && tabs.includes('Schedule'), `notebook tabs: ${tabs.join(', ')}`)
check(await page.locator('.fg-notebook-tabs').count() === 1, 'one tab strip')
check(await page.locator('.fg-field .fg-notebook-tabs').count() === 0, 'lines grid is not wrapped in a second tab strip')
check(await page.locator('.fg-field tr.fg-row').count() > 0, 'order lines are visible on the first tab')
await page.getByRole('tab', { name: 'Schedule' }).click()
await page.waitForTimeout(200)
check(await page.locator('input[id*="ordered_at"], input[wire\\:model*="ordered_at"], [id*="ordered_at"] input').count() > 0 || await page.getByLabel('Ordered at').count() > 0, 'schedule tab shows ordered at')
await page.screenshot({ path: `${out}/notebook-tabs.png` })

await page.goto(`${base}/admin/orders/1`)
await page.waitForSelector('.fg-entry tr.fg-row', { timeout: 15000 })
await ready()
const linesBefore = await page.locator('.fg-entry tr.fg-row').count()
await page.locator('.fg-entry .fg-search-toggle').click()
await page.getByRole('button', { name: 'Qty 2+' }).click()
await page.waitForTimeout(300)
const linesAfter = await page.locator('.fg-entry tr.fg-row').count()
check(linesAfter > 0 && linesAfter < linesBefore, `qty filter ${linesBefore} -> ${linesAfter}`)

const gridErrors = errors.filter((line) => !line.includes('filament-chrome-default.css'))
console.log(gridErrors.join('\n') || 'no new grid console errors')
check(gridErrors.length === 0, 'no new grid console errors')

await browser.close()

if (failures.length) {
  console.error(failures.join('\n'))
  process.exit(1)
}
