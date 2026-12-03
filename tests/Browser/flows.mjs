// Verifies: New with editable(false), pager range editor, multi-edit confirmation.
// Usage: node flows.mjs [new|pager|multi]   (multi needs ListOrders ->editable() in the demo app; restore afterwards)
import { chromium } from 'playwright'
import { homedir } from 'node:os'

const only = process.argv[2]
const base = 'http://localhost:8000'
const out = `${import.meta.dirname}/screenshots`
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
page.on('console', (m) => { if (['error', 'warning'].includes(m.type()) && !m.location().url.includes('filament-chrome-default.css')) errors.push(`[${m.type()}] ${m.text()}`) })
page.on('pageerror', (e) => errors.push(`[pageerror] ${e.message}`))

let failed = 0
const check = (label, ok, extra = '') => { if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'}  ${label}${extra ? '  -> ' + extra : ''}`) }
const settle = (ms = 500) => page.waitForTimeout(ms)
const readout = async () => (await page.locator('.fg-pager-value').innerText()).replace(/\s+/g, ' ').trim()
const rowCount = () => page.locator('tr.fg-row').count()
const numbers = async () => (await page.locator('tr.fg-row td[data-fg-cell="number"]').allInnerTexts()).map((t) => t.trim())
const fetches = []
page.on('request', (r) => { if (r.method() === 'POST' && (r.postData() || '').includes('"method":"callGrid"')) fetches.push((r.postData().match(/\\"(limit|offset)\\":\d+/g) || []).join(' ')) })

await page.goto(`${base}/admin/login`)
await page.fill('input[type=email]', 'admin@example.com')
await page.fill('input[type=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL(/\/admin(?!\/login)/)
await page.goto(`${base}/admin/orders`)
await page.waitForSelector('tr.fg-row')
await settle()

if (!only || only === 'new') {
  console.log('\n# New button')
  const newBtn = page.locator('[data-fg-new]:visible')
  check('exactly one New visible', (await newBtn.count()) === 1)
  const tag = await newBtn.evaluate((el) => el.tagName)
  const href = await newBtn.getAttribute('href')
  const editable = await page.evaluate(() => Alpine.$data(document.querySelector('.fg-root')).f.editable)
  console.log(`   editable=${editable} tag=${tag} href=${href} classes=${await newBtn.getAttribute('class')}`)
  await page.screenshot({ path: `${out}/new-button.png`, clip: { x: 240, y: 0, width: 1200, height: 260 } })
  if (!editable) {
    check('New is a link to the create page', tag === 'A' && /\/admin\/orders\/create$/.test(href || ''))
    await newBtn.click()
    await page.waitForURL(/\/admin\/orders\/create/)
    check('navigated to create page', true, page.url())
    await page.goto(`${base}/admin/orders`)
    await page.waitForSelector('tr.fg-row')
  } else {
    const before = await rowCount()
    await newBtn.click()
    await settle(300)
    check('inline New adds an editing row, no navigation', (await rowCount()) === before + 1 && page.url().endsWith('/admin/orders'))
    await page.keyboard.press('Escape')
    await settle(200)
    check('Escape discards the pristine new line', (await rowCount()) === before)
  }
}

if (!only || only === 'pager') {
  console.log('\n# Pager')
  const range = page.locator('[data-fg-pager-range]')
  const input = page.locator('[data-fg-pager-input]')
  const box = await range.boundingBox()
  check('initial readout', (await readout()) === '1-20 / 20', await readout())

  await range.click()
  await settle(100)
  const ibox = await input.boundingBox()
  check('input is visible and focused, same box as the readout (no jump)', await input.evaluate((el) => document.activeElement === el) && Math.abs(ibox.x - box.x) < 1.5 && Math.abs(ibox.width - box.width) < 1.5, JSON.stringify({ box, ibox }))
  await page.screenshot({ path: `${out}/pager-editing.png`, clip: { x: 900, y: 150, width: 540, height: 100 } })

  let n = fetches.length
  await input.fill('1-5')
  await page.keyboard.press('Enter')
  await page.waitForFunction(() => document.querySelectorAll('tr.fg-row').length === 5, null, { timeout: 5000 }).catch(() => {})
  check('Enter refetches immediately: 5 rows and matching readout', (await rowCount()) === 5 && (await readout()) === '1-5 / 20', `${await rowCount()} rows, ${await readout()}, fetches +${fetches.length - n} [${fetches.slice(n)}]`)
  check('exactly one fetch for the commit (no double blur)', fetches.length - n === 1)
  const first5 = await numbers()

  await page.locator('.fg-pager-btn').nth(1).click()
  await settle(800)
  const next5 = await numbers()
  check('next shows 6-10', (await readout()) === '6-10 / 20' && next5.length === 5 && next5[0] !== first5[0], await readout())
  await page.locator('.fg-pager-btn').nth(0).click()
  await settle(800)
  check('previous returns to 1-5 with the same rows', (await readout()) === '1-5 / 20' && JSON.stringify(await numbers()) === JSON.stringify(first5))

  // Escape cancels
  n = fetches.length
  await range.click()
  await input.fill('3-4')
  await page.keyboard.press('Escape')
  await settle(500)
  check('Escape cancels: readout, rows and fetches unchanged', (await readout()) === '1-5 / 20' && (await rowCount()) === 5 && fetches.length === n, await readout())
  check('editor closed after Escape', !(await range.evaluate((el) => el.matches('.fg-editing *'))))

  // invalid
  for (const bad of ['abc', '9-3', '99', '']) {
    n = fetches.length
    await range.click()
    await input.fill(bad)
    const flagged = await input.evaluate((el) => el.classList.contains('fg-invalid'))
    await page.keyboard.press('Enter')
    await settle(400)
    check(`invalid "${bad}" keeps the previous range, no fetch`, (await readout()) === '1-5 / 20' && fetches.length === n, `flagged=${flagged}`)
  }

  // blur commits
  n = fetches.length
  await range.click()
  await input.fill('2-4')
  await page.locator('.fg-toolbar').click({ position: { x: 600, y: 5 } })
  await page.waitForFunction(() => document.querySelectorAll('tr.fg-row').length === 3, null, { timeout: 5000 }).catch(() => {})
  check('blur commits: 3 rows, readout 2-4', (await rowCount()) === 3 && (await readout()) === '2-4 / 20', `${await readout()} fetches +${fetches.length - n}`)

  // grouped: group rows follow the live limit
  await page.evaluate(() => { const d = Alpine.$data(document.querySelector('.fg-root')); d.facets.groupBy = { column: 'status', interval: null }; d.offset = 0 })
  await page.evaluate(() => Alpine.$data(document.querySelector('.fg-root')).reload())
  await settle(800)
  await page.locator('.fg-group-row').first().click()
  await settle(800)
  const gl = await page.evaluate(() => { const d = Alpine.$data(document.querySelector('.fg-root')); const g = d.groups.find((x) => x.expanded); return { limit: d.limit, rowsLimit: g?.rowsLimit, rows: g?.rows.length, count: g?.count } })
  check('group page size follows the live limit', gl.rowsLimit === gl.limit && gl.rows <= gl.limit, JSON.stringify(gl))

  await page.goto(`${base}/admin/orders`)
  await page.waitForSelector('tr.fg-row')
}

if (only === 'multi') {
  console.log('\n# Multi-edit')
  const boxes = page.locator('.fg-row .fi-checkbox-input')
  await boxes.nth(0).click()
  await boxes.nth(1).click()
  const before = (await page.locator('tr.fg-row td[data-fg-cell="status"]').allInnerTexts()).slice(0, 3).map((t) => t.trim())
  console.log('   status before:', before)
  const target = before.slice(0, 2).includes('Cancelled') ? 'Shipped' : 'Cancelled'

  const startMulti = async () => {
    await page.locator('tr.fg-row').nth(0).locator('td[data-fg-cell="status"]').click()
    await page.locator('select[data-fg-editor="status"]').selectOption({ label: target })
  }

  await startMulti()
  const banner = page.locator('[data-fg-multi-banner]')
  check('banner names the column and count', /Status/.test(await banner.innerText()) && /2 selected/.test(await banner.innerText()), (await banner.innerText()).replace(/\s+/g, ' '))
  check('other selected row cell is marked as a target', (await page.locator('.fg-cell-multi-target').count()) === 1)
  await page.screenshot({ path: `${out}/multi-banner.png`, clip: { x: 240, y: 0, width: 1200, height: 420 } })

  await page.locator('[data-fg-multi-apply]').click()
  await page.waitForSelector('.fg-dialog')
  const dialogText = (await page.locator('.fg-dialog').innerText()).replace(/\s+/g, ' ')
  check('dialog names field, label value and record count', /Status/.test(dialogText) && dialogText.includes(target) && /Records\s*2/.test(dialogText) && /Update 2 records/.test(dialogText), dialogText)
  check('value is a label, not the raw id', !new RegExp(`New value\\s*${target.toLowerCase()}\\b`).test(dialogText))
  await settle(400)
  await page.screenshot({ path: `${out}/multi-dialog.png` })

  // cancel
  await page.locator('.fg-dialog .fg-btn-secondary').click()
  await settle(500)
  const afterCancel = (await page.locator('tr.fg-row td[data-fg-cell="status"]').allInnerTexts()).slice(0, 3).map((t) => t.trim())
  check('cancel: no edit mode, cells show the original values', (await page.locator('tr.fg-row-editing').count()) === 0 && JSON.stringify(afterCancel) === JSON.stringify(before), JSON.stringify(afterCancel))

  // enter on the cell opens the dialog rather than writing silently
  await startMulti()
  await page.keyboard.press('Enter')
  await page.waitForSelector('.fg-dialog')
  check('Enter on the cell opens the confirmation (no silent write)', true)
  await page.keyboard.press('Escape')
  await settle(400)
  check('Escape closes the dialog and leaves edit mode untouched data-wise', JSON.stringify((await page.locator('tr.fg-row td[data-fg-cell="status"]').allInnerTexts()).slice(0, 3).map((t) => t.trim())) === JSON.stringify(before))

  // confirm
  await startMulti()
  await page.locator('[data-fg-multi-apply]').click()
  await page.waitForSelector('.fg-dialog')
  await page.locator('[data-fg-dialog-confirm]').click()
  await settle(1200)
  const afterConfirm = (await page.locator('tr.fg-row td[data-fg-cell="status"]').allInnerTexts()).slice(0, 3).map((t) => t.trim())
  check('confirm: both rows updated, edit mode left, third row untouched', afterConfirm[0] === target && afterConfirm[1] === target && afterConfirm[2] === before[2] && (await page.locator('tr.fg-row-editing').count()) === 0 && (await banner.count()) === 0, JSON.stringify(afterConfirm))

  // single selection stays a normal inline edit
  await page.reload()
  await page.waitForSelector('tr.fg-row')
  await page.locator('.fg-row .fi-checkbox-input').nth(0).click()
  await page.locator('tr.fg-row').nth(0).locator('td[data-fg-cell="status"]').click()
  check('one selected row: normal inline edit (no multi banner)', (await page.locator('[data-fg-multi-banner]').count()) === 0 && (await page.locator('tr.fg-row-editing').count()) === 1)
}

console.log('\nconsole errors:', errors.length ? '\n' + errors.join('\n') : 'none')
console.log(failed ? `\n${failed} FAILED` : '\nall checks passed')
await browser.close()
process.exit(failed ? 1 : 0)
