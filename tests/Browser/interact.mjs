import { chromium } from 'playwright'
import { homedir } from 'node:os'

const base = 'http://localhost:8000'
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
page.on('console', (m) => { if (m.type() === 'error') errors.push(`[console] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))

const log = (...a) => console.log(...a)
const rows = () => page.locator('tr.fg-row')
const cell = (i, name) => rows().nth(i).locator(`td[data-fg-cell="${name}"]`)
const active = () => page.evaluate(() => document.activeElement?.getAttribute('data-fg-editor') + ' @row ' + document.activeElement?.closest('tr')?.dataset.fgRow)
const numbers = async () => (await page.locator('tr.fg-row td[data-fg-cell="number"]').allInnerTexts()).map((t) => t.trim())
const settle = (ms = 400) => page.waitForTimeout(ms)

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)
await page.goto(`${base}/admin/orders`)
await page.waitForSelector('tr.fg-row')
await settle()

// 1. Click a cell -> row edit mode, focus in that cell
const before = await numbers()
await cell(1, 'number').click()
await settle(150)
log('1. editing row count:', await page.locator('tr.fg-row-editing').count(), '| focus:', await active())

// 2. Type + Tab -> moves to next editable column
await page.keyboard.press('Control+A')
await page.keyboard.type(before[1] + '-X')
await page.keyboard.press('Tab')
log('2. after Tab focus:', await active())

// 3. Autocomplete
await page.keyboard.type('Ce')
await settle(600)
log('3. autocomplete items:', await page.locator('.fg-ac-item').allInnerTexts())
await page.screenshot({ path: `${import.meta.dirname}/screenshots/ac.png` })
await page.keyboard.press('Escape')
await settle(200)

// 4. Enter -> save & next row
await page.keyboard.press('Enter')
await settle(900)
log('4. row 1 number now:', (await cell(1, 'number').innerText()).trim(), '| editing:', await active())
await page.keyboard.press('Escape')
await settle(200)
log('   after Esc editing rows:', await page.locator('tr.fg-row-editing').count())

// 5. Validation error
await cell(0, 'number').click()
await page.keyboard.press('Control+A')
await page.keyboard.press('Backspace')
await page.keyboard.press('Enter')
await settle(900)
log('5. invalid cells:', await page.locator('td.fg-invalid').count(), '| still editing:', await page.locator('tr.fg-row-editing').count())
await page.screenshot({ path: `${import.meta.dirname}/screenshots/invalid.png` })
await page.keyboard.press('Escape')
await settle(300)

// restore number edited in step 2
await cell(1, 'number').click()
await page.keyboard.press('Control+A')
await page.keyboard.type(before[1])
await page.keyboard.press('Escape')
await settle(100)
await cell(1, 'number').click()
await page.keyboard.press('Control+A')
await page.keyboard.type(before[1])
await page.mouse.click(1300, 120)
await settle(900)
log('   restored:', (await cell(1, 'number').innerText()).trim() === before[1])

// 6. Quick toggle in read mode
const toggleBefore = await cell(2, 'is_urgent').locator('.fg-switch').getAttribute('aria-checked')
await cell(2, 'is_urgent').locator('.fg-switch').click()
await settle(800)
log('6. toggle', toggleBefore, '->', await cell(2, 'is_urgent').locator('.fg-switch').getAttribute('aria-checked'), '| editing:', await page.locator('tr.fg-row-editing').count())
await cell(2, 'is_urgent').locator('.fg-switch').click()
await settle(800)

// 7. Drag reorder: move row 0 to position 3
const handle = rows().nth(0).locator('.fg-handle')
const box = await handle.boundingBox()
const rowH = (await rows().nth(0).boundingBox()).height
await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2)
await page.mouse.down()
for (let i = 1; i <= 12; i++) {
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2 + (rowH * 3 * i) / 12)
  await page.waitForTimeout(16)
}
await page.screenshot({ path: `${import.meta.dirname}/screenshots/drag.png` })
await page.mouse.up()
await settle(900)
const afterDrag = await numbers()
log('7. drag order:', before.slice(0, 5).join(','), '=>', afterDrag.slice(0, 5).join(','))
await page.reload()
await page.waitForSelector('tr.fg-row')
await settle()
log('   persisted after reload:', (await numbers()).slice(0, 5).join(',') === afterDrag.slice(0, 5).join(','))

// put it back
{
  const h = rows().nth(3).locator('.fg-handle')
  const b = await h.boundingBox()
  await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2)
  await page.mouse.down()
  for (let i = 1; i <= 12; i++) {
    await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2 - (rowH * 3 * i) / 12)
    await page.waitForTimeout(16)
  }
  await page.mouse.up()
  await settle(900)
  log('   restored order:', (await numbers()).slice(0, 5).join(',') === before.slice(0, 5).join(','))
}

// 8. Multi-edit
await rows().nth(4).locator('td.fg-check-cell input').check()
await rows().nth(5).locator('td.fg-check-cell input').check()
log('8. selection chip:', (await page.locator('.fg-selection-chip').innerText()).trim())
const statusBefore = [await cell(4, 'status').innerText(), await cell(5, 'status').innerText()]
await cell(4, 'status').click()
await settle(150)
log('   multi editors visible:', await page.locator('tr.fg-row-editing [data-fg-editor]').count())
await rows().nth(4).locator('select').selectOption('cancelled')
await page.keyboard.press('Enter')
await settle(300)
log('   dialog:', (await page.locator('.fg-dialog-body').innerText().catch(() => 'none')).trim())
await page.screenshot({ path: `${import.meta.dirname}/screenshots/multi.png` })
await page.locator('[data-fg-dialog-confirm]').click()
await settle(900)
log('   statuses now:', await cell(4, 'status').innerText(), '/', await cell(5, 'status').innerText(), '(were', statusBefore.join('/'), ')')

// 9. Group by status via search panel
await page.locator('.fg-search-toggle').click()
await settle(200)
await page.screenshot({ path: `${import.meta.dirname}/screenshots/panel.png` })
await page.locator('.fg-panel .fg-menu-item', { hasText: 'Status' }).first().click()
await settle(900)
log('9. groups:', await page.locator('tr.fg-group-row').count())
await page.locator('tr.fg-group-row').first().click()
await settle(900)
log('   rows in first group:', await rows().count())
await page.mouse.click(1300, 120)
await settle(200)
await page.screenshot({ path: `${import.meta.dirname}/screenshots/grouped.png` })

// 10. Optional columns
await page.locator('.fg-col-toggler').click()
await settle(200)
await page.screenshot({ path: `${import.meta.dirname}/screenshots/columns.png` })
await page.locator('.fg-menu-check', { hasText: 'Created at' }).click()
await settle(200)
log('10. created_at header visible:', await page.locator('th[data-fg-column="created_at"]').count())

log(errors.join('\n') || 'no console errors')
await browser.close()
