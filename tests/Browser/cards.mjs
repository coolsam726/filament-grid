// Usage: node cards.mjs
//
// Mobile card layout (Grid::cards()): the Orders list opts in, everything else must not.
//   1. /admin/orders at 390x844 and 360x740: cards, titles are order numbers, customer / status / total shown,
//      no horizontal overflow, no drag handle, no table header.
//   2. Same page at 1280x800 and 641px: still the table.
//   3. Order view page (GridEntry, not opted in) at 390px: still a table.
//   4. Tapping a card opens the order; two cards ticked through the 44px checkbox show "2 selected".
//   5. Dark mode paints the cards from the theme tokens.
//   6. No grid console errors (filament-chrome-default.css 404 is pre-existing).
//
// Saves screenshots/cards-phone.png, cards-phone-360.png, cards-desktop.png, cards-view-unchanged.png,
// cards-selected.png and cards-phone-dark.png. Exits non-zero on any failure.
import { chromium } from 'playwright'
import { homedir } from 'node:os'

const base = 'http://localhost:8000'
const out = `${import.meta.dirname}/screenshots`
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })
const failures = []
const errors = []
const check = (ok, message) => {
  console.log(`${ok ? 'ok  ' : 'FAIL'} ${message}`)
  if (!ok) failures.push(message)
}

const login = await browser.newContext({ viewport: { width: 1280, height: 800 } })
const loginPage = await login.newPage()
await loginPage.goto(`${base}/admin/login`)
await loginPage.fill('input[type=email]', 'admin@example.com')
await loginPage.fill('input[type=password]', 'password')
await loginPage.click('button[type=submit]')
await loginPage.waitForURL(/\/admin(?!\/login)/)
const storageState = await login.storageState()
await login.close()

async function open(width, height, path, { touch = true } = {}) {
  const context = await browser.newContext({ storageState, viewport: { width, height }, deviceScaleFactor: 2, isMobile: touch && width <= 640, hasTouch: touch && width <= 640 })
  const page = await context.newPage()
  page.on('console', (m) => {
    if ((m.type() === 'error' || m.type() === 'warning') && !m.text().includes('filament-chrome-default.css') && !m.text().includes('404')) errors.push(`[${width}] ${m.text()}`)
  })
  page.on('pageerror', (e) => errors.push(`[${width}] pageerror ${e.message}`))
  await page.goto(`${base}${path}`)
  await page.waitForSelector('.fg-row', { timeout: 20000 })
  await page.waitForFunction(() => !document.querySelector('.fg-root[data-fg-booting]'), null, { timeout: 20000 })
  await page.waitForTimeout(300)

  return { page, context }
}

const rowInfo = (page) => page.evaluate(() => {
  const row = document.querySelector('.fg-page .fg-row')
  const display = (el) => (el ? getComputedStyle(el).display : null)
  const shown = (el) => !!el && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 0
  const label = (el) => (el ? getComputedStyle(el, '::before').content.replace(/^"|"$/g, '') : null)
  const cell = (name) => row.querySelector(`[data-fg-cell="${name}"]`)
  const titleCell = row.querySelector('.fg-card-title')
  const frame = document.querySelector('.fg-page .fg-frame')

  return {
    rowDisplay: display(row),
    theadDisplay: display(document.querySelector('.fg-page thead')),
    cards: document.querySelector('.fg-page').classList.contains('fg-cards'),
    title: titleCell?.dataset.fgCell ?? null,
    titleText: titleCell?.innerText.trim() ?? null,
    titleWeight: titleCell ? Number(getComputedStyle(titleCell).fontWeight) : 0,
    titleNoWrap: titleCell ? getComputedStyle(titleCell.querySelector('.fg-cell-content')).whiteSpace : null,
    numberText: cell('number')?.innerText.trim(),
    bodyShown: ['customer', 'status', 'total'].map((name) => [name, shown(cell(name)), label(cell(name)), cell(name)?.innerText.trim()]),
    handleVisible: shown(document.querySelector('.fg-page .fg-handle')),
    checkBox: (() => { const r = row.querySelector('.fg-check-cell').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)] })(),
    padding: getComputedStyle(row).paddingLeft,
    scrollWidth: document.documentElement.scrollWidth,
    frameOverflow: frame.scrollWidth - frame.clientWidth,
    rows: document.querySelectorAll('.fg-page .fg-row').length,
    rowBg: getComputedStyle(row).backgroundColor,
    pager: (() => { const p = document.querySelector('.fg-page .fg-pager'); return p ? [getComputedStyle(p).position, p.getBoundingClientRect().width] : null })(),
  }
})

// 1. Phones
for (const [width, height, shot] of [[390, 844, 'cards-phone.png'], [360, 740, 'cards-phone-360.png']]) {
  const { page, context } = await open(width, height, '/admin/orders')
  const info = await rowInfo(page)
  check(info.cards && info.rowDisplay === 'grid', `${width}px: rows are cards (display ${info.rowDisplay})`)
  check(info.theadDisplay === 'none', `${width}px: table header hidden`)
  check(info.title === 'number' && info.titleText === info.numberText && /\S/.test(info.titleText), `${width}px: card title is the order number (${info.titleText})`)
  check(info.titleWeight >= 600 && info.titleNoWrap === 'nowrap', `${width}px: title semibold, one line`)
  check(info.bodyShown.every(([, shown, label, text]) => shown && label && text), `${width}px: customer / status / total shown with labels ${JSON.stringify(info.bodyShown.map((x) => x[2]))}`)
  check(!info.handleVisible, `${width}px: drag handle hidden on phones`)
  check(info.checkBox[0] >= 44 && info.checkBox[1] >= 44, `${width}px: checkbox hit area ${info.checkBox.join('x')}`)
  check(info.padding === '14px', `${width}px: card padding ${info.padding}`)
  check(info.scrollWidth <= width + 1, `${width}px: no horizontal overflow of the page (${info.scrollWidth})`)
  check(info.frameOverflow <= 1, `${width}px: no horizontal scroll inside the frame (${info.frameOverflow})`)
  check(info.rows > 1, `${width}px: ${info.rows} cards`)
  check(info.pager?.[0] === 'sticky', `${width}px: pager is a sticky bar (${info.pager?.join(' ')})`)
  await page.screenshot({ path: `${out}/${shot}`, fullPage: false })

  if (width === 390) {
    await page.screenshot({ path: `${out}/cards-phone-full.png`, fullPage: true })
    await page.evaluate(() => document.documentElement.classList.add('dark'))
    await page.waitForTimeout(200)
    const dark = await rowInfo(page)
    check(dark.rowBg !== info.rowBg, `dark: card background follows the theme (${info.rowBg} -> ${dark.rowBg})`)
    await page.screenshot({ path: `${out}/cards-phone-dark.png`, fullPage: false })
    await page.evaluate(() => document.documentElement.classList.remove('dark'))

    // 4a. Select two cards through their checkboxes.
    await page.locator('.fg-page .fg-row .fg-check-cell').nth(0).tap()
    await page.locator('.fg-page .fg-row .fg-check-cell').nth(1).tap()
    await page.waitForSelector('.fg-selection-chip')
    const chip = (await page.locator('.fg-selection-chip').innerText()).replace(/\s+/g, ' ')
    check(/\b2\b/.test(chip), `selection chip shows 2 (${JSON.stringify(chip)})`)
    check(await page.locator('.fg-page .fg-row-selected').count() === 2, 'two cards carry the selected tint')
    check(page.url().endsWith('/admin/orders'), 'ticking a checkbox does not open the order')
    await page.screenshot({ path: `${out}/cards-selected.png` })
    await page.evaluate(() => window.scrollTo(0, 0))

    // 4b. Tapping a card opens its order (list is not editable, rows have record urls).
    await page.locator('.fg-selection-chip .fg-chip-close').tap()
    const expected = await page.evaluate(() => document.querySelector('.fg-page .fg-row .fg-card-title').innerText.trim())
    await page.locator('.fg-page .fg-row').first().locator('[data-fg-cell="status"]').tap()
    await page.waitForURL(/\/admin\/orders\/[^/]+/, { timeout: 10000 })
    check(true, `tapping a card opens the order (${page.url().replace(base, '')}, ${expected})`)

    // 3. The order view page: its lines GridEntry did not opt in, so it stays a table at 390px.
    await page.goto(page.url().replace(/\/edit$/, ''))
    await page.waitForSelector('.fg-entry .fg-row', { timeout: 20000 })
    await page.waitForFunction(() => !document.querySelector('.fg-root[data-fg-booting]'), null, { timeout: 20000 })
    await page.waitForTimeout(300)
    const view = await page.evaluate(() => {
      const root = document.querySelector('.fg-entry')
      const row = root.querySelector('.fg-row')

      return {
        cards: root.classList.contains('fg-cards'),
        rowDisplay: getComputedStyle(row).display,
        theadDisplay: getComputedStyle(root.querySelector('thead')).display,
        tableDisplay: getComputedStyle(root.querySelector('table')).display,
      }
    })
    check(!view.cards && view.rowDisplay === 'table-row' && view.tableDisplay === 'table' && view.theadDisplay !== 'none', `view page lines grid is still a table at 390px (${JSON.stringify(view)})`)
    await page.screenshot({ path: `${out}/cards-view-unchanged.png`, fullPage: true })
  }

  await context.close()
}

// 2. Wider screens keep the table, cards() or not.
for (const [width, height, shot] of [[1280, 800, 'cards-desktop.png'], [641, 800, null]]) {
  const { page, context } = await open(width, height, '/admin/orders', { touch: false })
  const info = await rowInfo(page)
  check(info.rowDisplay === 'table-row' && info.theadDisplay !== 'none', `${width}px: still the table (row ${info.rowDisplay}, thead ${info.theadDisplay})`)
  check(info.handleVisible, `${width}px: drag handle still offered`)
  check(await page.evaluate(() => getComputedStyle(document.querySelector('.fg-page .fg-cardbar')).display === 'none'), `${width}px: card header strip hidden`)
  if (shot) await page.screenshot({ path: `${out}/${shot}` })
  await context.close()
}

const grid = errors.filter((e) => !/favicon|Failed to load resource/.test(e))
check(grid.length === 0, `no console errors${grid.length ? '\n' + grid.join('\n') : ''}`)

await browser.close()

if (failures.length) {
  console.error(`\n${failures.length} failure(s)`)
  process.exit(1)
}

console.log('\nall card checks passed')
