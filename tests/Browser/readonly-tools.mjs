import { chromium } from 'playwright'
import { homedir } from 'node:os'

const base = 'http://localhost:8000'
const shots = `${import.meta.dirname}/screenshots`
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
const ignoreMissing = (url) => url.includes('filament-chrome-default.css')
page.on('response', (response) => {
  if (response.status() !== 404) return
  const url = response.url()
  if (ignoreMissing(url)) return
  errors.push(`[404] ${url}`)
})
page.on('console', (message) => {
  if (message.type() !== 'error') return
  const text = message.text()
  if (text.includes('filament-chrome-default.css')) return
  if (text.includes('Failed to load resource')) return
  errors.push(`[console] ${text}`)
})
page.on('pageerror', (error) => errors.push(`[pageerror] ${error.message}`))

const log = (...args) => console.log(...args)
const settle = (ms = 400) => page.waitForTimeout(ms)
const rowText = () => page.locator('tr.fg-row').first().innerText().then((text) => text.replace(/\s+/g, ' ').trim())

const fail = (message) => {
  throw new Error(message)
}

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)

await page.goto(`${base}/admin/orders`)
await page.waitForSelector('.fg-page:not([data-fg-booting]) tr.fg-row', { timeout: 15000 })
await settle()

const rowCount = await page.locator('tr.fg-row').count()
const menuCount = await page.locator('[data-fg-record-menu]').count()
if (menuCount !== rowCount || rowCount < 2) fail(`expected a menu on every row, got ${menuCount} menus and ${rowCount} rows`)

const actionNames = await page.evaluate(() => {
  const data = window.Alpine?.$data(document.querySelector('.fg-page'))
  if (!data) return null
  return data.rows.map((row) => (row.actions || []).map((action) => action.name))
})
if (actionNames && !actionNames.every((names) => names.includes('view') && names.includes('edit') && !names.includes('delete'))) {
  fail(`record actions: ${JSON.stringify(actionNames)}`)
}
log('1. menus', menuCount, actionNames ? `alpine ${actionNames.length} rows with view+edit` : 'alpine unavailable')

await page.locator('[data-fg-record-menu]').first().click()
await page.waitForSelector('a[data-fg-record-action="view"]')
const viewHref = await page.locator('a[data-fg-record-action="view"]').getAttribute('href')
const editHref = await page.locator('a[data-fg-record-action="edit"]').getAttribute('href')
if (!viewHref || !editHref?.includes('/edit')) fail(`bad action urls view=${viewHref} edit=${editHref}`)
await page.screenshot({ path: `${shots}/record-actions.png` })
log('2. screenshot record-actions', viewHref, editHref)
await page.keyboard.press('Escape')
await settle(150)

const beforeSearch = await page.locator('tr.fg-row').count()
const number = (await page.locator('tr.fg-row td[data-fg-cell="number"]').first().innerText()).trim()
await page.locator('.fg-search-input').click()
await page.locator('.fg-search-input').fill(number)
await page.keyboard.press('Enter')
await page.waitForFunction((count) => document.querySelectorAll('tr.fg-row').length < count, beforeSearch, { timeout: 10000 })
const searched = await page.locator('tr.fg-row').count()
log('3. search', number, beforeSearch, '->', searched)
await page.locator('.fg-facet-search .fg-facet-remove').click()
await page.waitForFunction((count) => document.querySelectorAll('tr.fg-row').length >= count, beforeSearch, { timeout: 10000 })
log('4. search cleared', await page.locator('tr.fg-row').count())

const beforeFilter = await page.locator('tr.fg-row').count()
await page.locator('.fg-search-toggle').click()
await page.locator('.fg-panel').getByRole('button', { name: 'Urgent', exact: true }).click()
await page.waitForSelector('.fg-facet-filters')
await page.waitForFunction((count) => document.querySelectorAll('tr.fg-row').length < count, beforeFilter, { timeout: 10000 })
log('5. urgent filter', beforeFilter, '->', await page.locator('tr.fg-row').count())
await page.locator('.fg-facet-filters .fg-facet-remove').click()
await page.waitForFunction((count) => document.querySelectorAll('tr.fg-row').length >= count, beforeFilter, { timeout: 10000 })
log('6. filter cleared', await page.locator('tr.fg-row').count())

const panel = page.locator('.fg-panel')
if (!(await panel.isVisible().catch(() => false))) {
  await page.locator('.fg-search-toggle').click()
  await panel.waitFor({ state: 'visible' })
}
await panel.locator('.fg-menu-item', { hasText: 'Customer' }).first().click()
await page.waitForSelector('tr.fg-group-row', { timeout: 10000 })
const groups = await page.locator('tr.fg-group-row').count()
if (groups < 1) fail('group headers missing')
log('7. grouped by customer', groups)
await page.locator('.fg-facet-groupBy .fg-facet-remove').click()
await page.waitForFunction(() => document.querySelectorAll('tr.fg-group-row').length === 0 && document.querySelectorAll('tr.fg-row').length > 0, null, { timeout: 10000 })
log('8. grouping cleared', await page.locator('tr.fg-row').count())

const ascWait = rowText()
await page.locator('th[data-fg-column="total"]').click()
const afterAsc = (await page.waitForFunction((previous) => {
  const row = document.querySelector('tr.fg-row')
  const text = row ? row.innerText.replace(/\s+/g, ' ').trim() : ''
  return text && text !== previous ? text : null
}, await ascWait, { timeout: 10000 })).jsonValue()
await page.locator('th[data-fg-column="total"]').click()
const afterDesc = (await page.waitForFunction((previous) => {
  const row = document.querySelector('tr.fg-row')
  const text = row ? row.innerText.replace(/\s+/g, ' ').trim() : ''
  return text && text !== previous ? text : null
}, afterAsc, { timeout: 10000 })).jsonValue()
if (afterAsc === afterDesc) fail(`total sort did not reverse (${afterDesc})`)
log('9. total sort reversed')

await page.goto(editHref)
await page.waitForURL(/\/edit/)
log('10. edit navigates', page.url())

await page.goto(viewHref)
await page.waitForSelector('.fg-entry:not([data-fg-booting]) .fg-search', { timeout: 15000 })
await settle()
const entry = page.locator('.fg-entry')
if (await entry.locator('.fg-editor:visible, .fg-add-line-row:visible, [data-fg-new]:visible').count()) fail('read-only entry shows editors or add-line')

const descriptions = (await entry.locator('td[data-fg-cell="description"]').allInnerTexts()).map((text) => text.trim()).filter(Boolean)
if (descriptions.length < 2) fail(`expected several lines, got ${descriptions.length}`)
const others = descriptions.slice(1).join('\n').toLowerCase()
let fragment = descriptions[0]
for (let length = Math.min(descriptions[0].length, 18); length >= 4; length -= 1) {
  let unique = false
  for (let index = 0; index + length <= descriptions[0].length; index += 1) {
    const slice = descriptions[0].slice(index, index + length).trim()
    if (slice.length < 4 || others.includes(slice.toLowerCase())) continue
    fragment = slice
    unique = true
    break
  }
  if (unique) break
}
const lineCount = descriptions.length
await entry.locator('.fg-search-input').click()
await entry.locator('.fg-search-input').fill(fragment)
await page.keyboard.press('Enter')
await page.waitForFunction((count) => document.querySelectorAll('.fg-entry tr.fg-row').length < count, lineCount, { timeout: 5000 })
const matched = (await entry.locator('td[data-fg-cell="description"]').allInnerTexts()).map((text) => text.trim())
if (!matched.length || matched.some((text) => !text.toLowerCase().includes(fragment.toLowerCase()))) {
  fail(`search fragment "${fragment}" left ${JSON.stringify(matched)}`)
}
log('11. entry search', fragment, lineCount, '->', matched.length)
await page.screenshot({ path: `${shots}/readonly-entry-tools.png` })
await entry.locator('.fg-facet-search .fg-facet-remove').click()
await page.waitForFunction((count) => document.querySelectorAll('.fg-entry tr.fg-row').length >= count, lineCount, { timeout: 5000 })
log('12. entry search cleared', await entry.locator('tr.fg-row').count())

if (await entry.locator('.fg-search-toggle').count()) {
  await entry.locator('.fg-search-toggle').click()
  await page.locator('.fg-panel').getByRole('button', { name: 'Product', exact: true }).click()
  await page.waitForSelector('.fg-entry tr.fg-group-row', { timeout: 5000 })
  await entry.locator('tr.fg-group-row').first().click()
  await settle(200)
  log('13. entry grouped', await entry.locator('tr.fg-group-row').count(), 'headers, expanded rows', await entry.locator('tr.fg-row').count())
  await entry.locator('.fg-facet-groupBy .fg-facet-remove').click()
  await page.waitForFunction(() => document.querySelectorAll('.fg-entry tr.fg-group-row').length === 0, null, { timeout: 5000 })
}

const columnValues = (column) => entry.locator(`td[data-fg-cell="${column}"]`).allInnerTexts().then((values) => values.map((value) => value.trim()).join('|'))
const reversedBy = async (column) => {
  await entry.locator(`th[data-fg-column="${column}"]`).click()
  await settle(200)
  const first = await columnValues(column)
  await entry.locator(`th[data-fg-column="${column}"]`).click()
  await settle(200)
  const second = await columnValues(column)
  return first !== second ? `${column} ${first} -> ${second}` : null
}
const entrySort = (await reversedBy('quantity')) || (await reversedBy('unit_price'))
if (!entrySort) fail('entry header sort did not reverse quantity or unit price')
log('14. entry sort', entrySort)

if (await entry.locator('.fg-editor:visible, .fg-add-line-row:visible, [data-fg-new]:visible').count()) fail('editors appeared after using the tools')

const relevant = errors.filter((error) => !error.includes('filament-chrome-default.css'))
if (relevant.length) fail(relevant.join('\n'))
log('no console errors')
await browser.close()
