import { chromium } from 'playwright'
import { homedir } from 'node:os'

const mode = process.argv[2] || 'picker'
const base = 'http://localhost:8000'
const orderId = 1

const browser = await chromium.launch({
  executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome`,
})
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
const errors = []
page.on('console', (m) => {
  if (m.type() === 'error') {
    const text = m.text()
    if (text.includes('status of 404 (Not Found)')) return
    errors.push(`[console] ${text}`)
  }
})
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))
page.on('response', (r) => {
  if (r.status() === 404 && !r.url().includes('filament-chrome-default.css')) {
    errors.push(`[404] ${r.url()}`)
  }
})
page.on('dialog', (d) => {
  errors.push(`[dialog] ${d.message()}`)
  d.dismiss()
})

const assert = (cond, msg) => {
  if (!cond) throw new Error(`ASSERTION FAILED: ${msg}`)
  console.log(`  OK: ${msg}`)
}

const settle = (ms = 400) => page.waitForTimeout(ms)

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

const field = page.locator('.fg-field')
const rows = () => field.locator('tr.fg-row')

if (mode === 'native') {
  console.log('=== Testing native(true) ===')
  await page.goto(`${base}/admin/orders/${orderId}/edit`)
  await page.waitForSelector('.fg-field tr.fg-row')
  await settle()

  const dateCell = rows().nth(0).locator('td[data-fg-cell="created_at"]')
  await dateCell.click()
  await settle(250)

  const nativeInput = dateCell.locator('input[type="date"]')
  assert((await nativeInput.count()) === 1, 'native(true) renders <input type="date">')
  assert((await nativeInput.getAttribute('min')) === '2026-12-02', 'native input has min="2026-12-02"')
  assert((await nativeInput.getAttribute('max')) === '2026-12-25', 'native input has max="2026-12-25"')

  await page.screenshot({ path: `${import.meta.dirname}/screenshots/date-native.png`, fullPage: true })
  console.log('  Saved screenshots/date-native.png')

  // Test min/max server validation rejection (set out-of-range value directly)
  await nativeInput.fill('2026-11-15')
  await nativeInput.dispatchEvent('input')
  await page.keyboard.press('Enter')
  await settle(700)
  const isInvalid = await dateCell.evaluate((el) => el.classList.contains('fg-invalid'))
  const errTitle = await dateCell.getAttribute('title')
  assert(isInvalid, `out-of-range date 2026-11-15 rejected with fg-invalid (title: "${errTitle}")`)

  // Escape discards the invalid edit
  await page.keyboard.press('Escape')
  await settle(300)
  assert((await field.locator('tr.fg-row-editing').count()) === 0, 'Escape discards invalid edit')

  // Edit to valid date 2026-12-10, press Enter, save form with Ctrl+S, reload & assert persisted
  await dateCell.click()
  await settle(200)
  await dateCell.locator('input[type="date"]').fill('2026-12-10')
  await dateCell.locator('input[type="date"]').dispatchEvent('input')
  await page.keyboard.press('Enter')
  await settle(600)
  assert((await dateCell.innerText()).trim() === 'Dec 10, 2026', 'Enter commits valid date and formats as Dec 10, 2026')

  await page.keyboard.press('Control+s')
  await settle(1500)

  await page.reload()
  await page.waitForSelector('.fg-field tr.fg-row')
  await settle(400)
  const persisted = (await rows().nth(0).locator('td[data-fg-cell="created_at"]').innerText()).trim()
  assert(persisted === 'Dec 10, 2026', `native(true) saved value persisted after reload (got "${persisted}")`)
} else {
  console.log('=== Testing native(false) ===')
  await page.goto(`${base}/admin/orders/${orderId}/edit`)
  await page.waitForSelector('.fg-field tr.fg-row')
  await settle()

  const dateCell = rows().nth(0).locator('td[data-fg-cell="created_at"]')
  await dateCell.click()
  await settle(350)

  const trigger = dateCell.locator('input.fg-date-trigger')
  const popover = page.locator('[data-fg-date-picker]')
  assert((await trigger.count()) === 1, 'native(false) renders readonly trigger input (not native date input)')
  assert((await dateCell.locator('input[type="date"]').count()) === 0, 'no native <input type="date"> rendered')
  assert(await popover.isVisible(), 'clicking cell opens teleported date picker popover')

  // Verify minDate/maxDate disabled days inside December 2026
  const dec1 = popover.locator('button.fg-dp-day', { hasText: /^1$/ }).first()
  const dec28 = popover.locator('button.fg-dp-day', { hasText: /^28$/ }).first()
  const dec15 = popover.locator('button.fg-dp-day', { hasText: /^15$/ }).first()
  assert(await dec1.isDisabled(), 'Dec 1 (before minDate 2026-12-02) is disabled')
  assert(await dec28.isDisabled(), 'Dec 28 (after maxDate 2026-12-25) is disabled')
  assert(!(await dec15.isDisabled()), 'Dec 15 (within min/max) is enabled')

  // Verify popover is teleported inside .fg-portal (not clipped inside td)
  const inPortal = await popover.evaluate((el) => Boolean(el.closest('.fg-portal')))
  assert(inPortal, 'picker popover is teleported into .fg-portal')

  await page.screenshot({ path: `${import.meta.dirname}/screenshots/date-picker.png`, fullPage: true })
  console.log('  Saved screenshots/date-picker.png')

  // Test Escape: first Escape closes popover while staying in edit mode; second Escape discards row edit
  await page.keyboard.press('Escape')
  await settle(250)
  assert(!(await popover.isVisible()), 'first Escape closes picker popover')
  assert((await field.locator('tr.fg-row-editing').count()) === 1, 'row stays in edit mode after first Escape')

  await page.keyboard.press('Escape')
  await settle(300)
  assert((await field.locator('tr.fg-row-editing').count()) === 0, 'second Escape discards row edit')

  // Test Tab from open picker moves to next cell cleanly without closing edit mode
  await dateCell.click()
  await settle(300)
  assert(await popover.isVisible(), 'picker re-opens on cell click')
  await page.keyboard.press('Shift+Tab')
  await settle(300)
  assert(!(await popover.isVisible()), 'Shift+Tab closes picker popover')
  const activeCol = await page.evaluate(() => document.activeElement?.closest('[data-fg-cell]')?.dataset?.fgCell || null)
  assert(activeCol === 'unit_price', `Shift+Tab moved focus to previous editable cell unit_price (got "${activeCol}")`)

  // Tab forward back into created_at (focuses trigger without auto-opening), Space opens picker
  await page.keyboard.press('Tab')
  await settle(250)
  const backCol = await page.evaluate(() => document.activeElement?.closest('[data-fg-cell]')?.dataset?.fgCell || null)
  assert(backCol === 'created_at', `Tab moved focus back to created_at (got "${backCol}")`)
  assert(!(await popover.isVisible()), 'Tabbing into cell focuses trigger without auto-opening popover')
  await page.keyboard.press('Space')
  await settle(250)
  assert(await popover.isVisible(), 'Space opens date picker popover')

  // Pick Dec 15 -> closeOnDateSelection closes popover -> Enter commits row
  await dec15.click()
  await settle(250)
  assert(!(await popover.isVisible()), 'selecting a day closes picker (closeOnDateSelection)')
  assert((await trigger.inputValue()) === 'Dec 15, 2026', 'trigger reflects formatted picked date Dec 15, 2026')

  await page.keyboard.press('Enter')
  await settle(600)
  assert((await dateCell.innerText()).trim() === 'Dec 15, 2026', 'Enter commits row with Dec 15, 2026')

  // Save Order form via Ctrl+S and reload to verify persistence
  await page.keyboard.press('Control+s')
  await settle(1500)

  await page.reload()
  await page.waitForSelector('.fg-field tr.fg-row')
  await settle(400)
  const persisted = (await rows().nth(0).locator('td[data-fg-cell="created_at"]').innerText()).trim()
  assert(persisted === 'Dec 15, 2026', `native(false) saved value persisted after reload (got "${persisted}")`)

  // Verify GridEntry infolist on /admin/orders/1 displays the same formatted date
  await page.goto(`${base}/admin/orders/${orderId}`)
  await page.waitForSelector('.fg-entry tr.fg-row')
  await settle(400)
  const infolistCell = (await page.locator('.fg-entry tr.fg-row').first().locator('td[data-fg-cell="created_at"]').innerText()).trim()
  assert(infolistCell === 'Dec 15, 2026', `GridEntry infolist renders same formatted date "${infolistCell}"`)

  // Verify OrdersGrid on /admin/orders remains read-only and renders DateColumns cleanly
  await page.goto(`${base}/admin/orders`)
  await page.waitForSelector('.fg-row')
  await settle(400)
  await page.locator('.fg-row td[data-fg-cell="ordered_at"]').first().click()
  await settle(250)
  assert((await page.locator('[data-fg-editor]').count()) === 0, 'OrdersGrid stays read-only (editable(false))')
}

console.log(errors.length ? `ERRORS:\n${errors.join('\n')}` : 'NO CONSOLE/PAGE ERRORS')
await browser.close()
if (errors.length) process.exit(1)
