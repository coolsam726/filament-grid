// Usage: node columns-scroll.mjs
//
// Columns stay readable between the phone cards (640px) and a wide desktop.
//   1. /admin/orders at 900x800: Number and Customer are not crushed to a few characters,
//      the first data column is at least 100px, and .fg-scroll overflows so it can be scrolled.
//   2. Scrolling to the end shows Created at and Total, still aligned with their headers.
//   3. At 1280x800 a scrollbar appears only when the column floors are wider than the frame.
//   4. At 390x844 the orders list is still cards, with no leftover horizontal scrollbar.
//   5. No new grid console errors (filament-chrome-default.css 404 is pre-existing).
//
// Saves screenshots/columns-mid.png, columns-mid-scrolled.png, columns-wide.png, columns-phone.png.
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

const login = await browser.newContext({ viewport: { width: 1280, height: 800 } })
const loginPage = await login.newPage()
await loginPage.goto(`${base}/admin/login`)
await loginPage.fill('input[type=email]', 'admin@example.com')
await loginPage.fill('input[type=password]', 'password')
await loginPage.click('button[type=submit]')
await loginPage.waitForURL(/\/admin(?!\/login)/)
const storageState = await login.storageState()
await login.close()

function watch(page, width) {
  page.on('console', (message) => {
    if ((message.type() === 'error' || message.type() === 'warning') && !message.text().includes('filament-chrome-default.css') && !message.text().includes('404')) {
      errors.push(`[${width}] ${message.text()}`)
    }
  })
  page.on('pageerror', (error) => errors.push(`[${width}] pageerror ${error.message}`))
}

async function open(width, height, path) {
  const context = await browser.newContext({
    storageState,
    viewport: { width, height },
    deviceScaleFactor: 2,
    isMobile: width <= 640,
    hasTouch: width <= 640,
  })
  const page = await context.newPage()
  watch(page, width)
  await page.goto(`${base}${path}`)
  await page.waitForSelector('.fg-row', { timeout: 20000 })
  await page.waitForFunction(() => !document.querySelector('.fg-root[data-fg-booting]'), null, { timeout: 20000 })
  await page.waitForTimeout(300)

  return { page, context }
}

const gridMetrics = (page) => page.evaluate(() => {
  const root = document.querySelector('.fg-page')
  const scroller = root.querySelector('.fg-scroll')
  const frame = root.querySelector('.fg-frame')
  const table = scroller.querySelector('.fg-table')
  const bar = root.querySelector('.fg-xbar')
  const seen = (name) => {
    const cell = root.querySelector(`.fg-row [data-fg-cell="${name}"]`)
    const content = cell?.querySelector('.fg-cell-content')
    const header = root.querySelector(`th[data-fg-column="${name}"] .fg-th-label`)

    if (!cell || !content) return null

    const text = content.innerText.replace(/\s+/g, ' ').trim()
    const fits = content.scrollWidth <= content.clientWidth + 1
    const chars = fits ? text.length : Math.floor(text.length * content.clientWidth / Math.max(1, content.scrollWidth))

    return {
      width: Math.round(cell.getBoundingClientRect().width),
      text,
      chars,
      fits,
      header: header?.innerText.trim() ?? '',
      headerFits: header ? header.scrollWidth <= header.clientWidth + 1 : false,
    }
  }
  const styleWidth = parseFloat(table.style.width) || 0
  const barBox = bar ? bar.getBoundingClientRect() : null

  return {
    tables: root.querySelectorAll('.fg-table').length,
    footer: !!table.querySelector('tfoot'),
    rowDisplay: getComputedStyle(root.querySelector('.fg-row')).display,
    theadDisplay: getComputedStyle(root.querySelector('thead')).display,
    cards: root.classList.contains('fg-cards'),
    more: frame.classList.contains('fg-more-x'),
    fade: getComputedStyle(frame, '::after').content,
    scrollWidth: scroller.scrollWidth,
    clientWidth: scroller.clientWidth,
    styleWidth,
    overflow: getComputedStyle(scroller).overflow,
    pageScroll: document.documentElement.scrollWidth,
    bar: barBox && getComputedStyle(bar).display !== 'none' ? { width: Math.round(barBox.width), height: Math.round(barBox.height) } : null,
    menus: root.querySelectorAll('[data-fg-record-menu]').length,
    number: seen('number'),
    customer: seen('customer'),
  }
})

// 1. Mid width: readable columns, horizontal overflow, visible bar and fade.
const mid = await open(900, 800, '/admin/orders')
const midInfo = await gridMetrics(mid.page)
check(midInfo.tables === 1, `900: one table (${midInfo.tables})`)
check(midInfo.footer, '900: footer totals live in that table')
check(midInfo.rowDisplay === 'table-row', `900: still a table (${midInfo.rowDisplay})`)
check(midInfo.number?.width >= 100, `900: Number column is ${midInfo.number?.width}px`)
check(midInfo.customer?.width >= 100, `900: Customer column is ${midInfo.customer?.width}px`)
check(midInfo.number?.chars > 3 && midInfo.number?.fits, `900: Number shows "${midInfo.number?.text}" (${midInfo.number?.chars} chars)`)
check(midInfo.customer?.chars > 3, `900: Customer shows ${midInfo.customer?.chars} chars of "${midInfo.customer?.text}"`)
check(midInfo.number?.headerFits && midInfo.customer?.headerFits, '900: Number and Customer headers fit')
check(midInfo.scrollWidth > midInfo.clientWidth, `900: .fg-scroll overflows (${midInfo.scrollWidth} > ${midInfo.clientWidth})`)
check(midInfo.bar && midInfo.bar.height >= 4 && midInfo.bar.width > 100, `900: horizontal bar is visible (${midInfo.bar?.width}x${midInfo.bar?.height})`)
check(midInfo.more && midInfo.fade !== 'none', '900: right-edge fade while columns are clipped')
check(midInfo.pageScroll <= 901, `900: the page itself does not scroll sideways (${midInfo.pageScroll})`)
check(midInfo.menus > 0, `900: record action menus still render (${midInfo.menus})`)
await mid.page.screenshot({ path: `${out}/columns-mid.png` })

await mid.page.click('.fg-page .fg-col-toggler')
await mid.page.waitForSelector('.fg-popover')
await mid.page.locator('.fg-menu-item', { hasText: 'Created at' }).click()
await mid.page.keyboard.press('Escape')
await mid.page.waitForSelector('th[data-fg-column="created_at"]')
await mid.page.evaluate(() => {
  const scroller = document.querySelector('.fg-page .fg-scroll')
  scroller.scrollLeft = scroller.scrollWidth
})
await mid.page.waitForTimeout(200)

const scrolled = await mid.page.evaluate(() => {
  const scroller = document.querySelector('.fg-page .fg-scroll')
  const frame = document.querySelector('.fg-page .fg-frame')
  const view = scroller.getBoundingClientRect()
  const column = (name) => {
    const header = document.querySelector(`th[data-fg-column="${name}"]`)
    const cell = document.querySelector(`.fg-row [data-fg-cell="${name}"]`)
    const content = cell?.querySelector('.fg-cell-content')

    if (!header || !cell || !content) return null

    const headerBox = header.getBoundingClientRect()
    const cellBox = cell.getBoundingClientRect()

    return {
      text: content.innerText.replace(/\s+/g, ' ').trim(),
      fits: content.scrollWidth <= content.clientWidth + 1,
      width: Math.round(headerBox.width),
      aligned: Math.abs(headerBox.left - cellBox.left) <= 1,
      inView: headerBox.left >= view.left - 1 && headerBox.right <= view.right + 2,
    }
  }

  return {
    more: frame.classList.contains('fg-more-x'),
    atEnd: scroller.scrollLeft >= scroller.scrollWidth - scroller.clientWidth - 1,
    total: column('total'),
    created: column('created_at'),
    number: column('number'),
  }
})
check(scrolled.atEnd, '900: scrolled to the last columns')
check(scrolled.total?.inView && scrolled.total?.fits && scrolled.total?.aligned, `900: Total "${scrolled.total?.text}" is fully visible and aligned`)
check(scrolled.created?.inView && scrolled.created?.fits && scrolled.created?.aligned && scrolled.created?.width >= 100, `900: Created at "${scrolled.created?.text}" is fully visible and aligned`)
check(scrolled.number && !scrolled.number.inView, '900: scrolling moves the first columns with the header')
check(!scrolled.more, '900: the right-edge fade leaves once those columns are in view')
await mid.page.screenshot({ path: `${out}/columns-mid-scrolled.png` })

// A saved drag width (down to the 40px resize floor) wins over the readable default.
// Wait out the preference debounce from showing Created at, then write the width ourselves.
await mid.page.waitForTimeout(500)
await mid.page.evaluate(() => {
  const root = document.querySelector('.fg-page')
  const data = Alpine.$data(root)
  localStorage.setItem(data.preferenceStorageKey, JSON.stringify({ visible: data.prefs.visible, widths: { number: 40 }, perPage: data.prefs.perPage }))
})
await mid.page.reload()
await mid.page.waitForSelector('.fg-row')
await mid.page.waitForFunction(() => !document.querySelector('.fg-root[data-fg-booting]'))
await mid.page.waitForTimeout(200)
const saved = await mid.page.evaluate(() => ({
  number: Math.round(document.querySelector('th[data-fg-column="number"]').getBoundingClientRect().width),
  customer: Math.round(document.querySelector('th[data-fg-column="customer"]').getBoundingClientRect().width),
}))
check(saved.number >= 40 && saved.number <= 48, `900: saved Number width stays ${saved.number}px`)
check(saved.customer >= 100, `900: Customer stays readable beside a narrowed column (${saved.customer}px)`)
await mid.context.close()

// 2. Wide desktop. The open sidebar leaves the frame narrower than the column floors at 1280,
// so a scrollbar there is the overflow of those floors, not an empty track.
const wide = await open(1280, 800, '/admin/orders')
const wideInfo = await gridMetrics(wide.page)
const wideOverflow = wideInfo.scrollWidth - wideInfo.clientWidth
if (wideInfo.styleWidth <= wideInfo.clientWidth + 1) {
  check(wideOverflow < 2, `1280: no horizontal scrollbar when columns fit (overflow ${wideOverflow}px)`)
} else {
  check(wideOverflow > 1 && wideOverflow <= wideInfo.styleWidth - wideInfo.clientWidth + 2, `1280: scrollbar is the column floors that exceed the frame (${wideOverflow}px, columns ${wideInfo.styleWidth}px, frame ${wideInfo.clientWidth}px)`)
}
check(wideInfo.rowDisplay === 'table-row', '1280: still a table')
check(wideInfo.pageScroll <= 1281, `1280: the page itself does not scroll sideways (${wideInfo.pageScroll})`)
await wide.page.screenshot({ path: `${out}/columns-wide.png` })
await wide.context.close()

// 3. Phone cards.
const phone = await open(390, 844, '/admin/orders')
const phoneInfo = await gridMetrics(phone.page)
check(phoneInfo.cards && phoneInfo.rowDisplay === 'grid', `390: rows are cards (${phoneInfo.rowDisplay})`)
check(phoneInfo.theadDisplay === 'none', '390: table header hidden')
check(phoneInfo.overflow === 'visible', `390: scroll container does not scroll (${phoneInfo.overflow})`)
check(phoneInfo.scrollWidth - phoneInfo.clientWidth <= 1, `390: no horizontal scrollbar (${phoneInfo.scrollWidth - phoneInfo.clientWidth})`)
check(!phoneInfo.bar, '390: no leftover horizontal bar')
check(phoneInfo.pageScroll <= 391, `390: the page does not scroll sideways (${phoneInfo.pageScroll})`)
check(phoneInfo.number?.width >= 100 && phoneInfo.number?.chars > 3, `390: card title is readable (${phoneInfo.number?.width}px, "${phoneInfo.number?.text}")`)
await phone.page.screenshot({ path: `${out}/columns-phone.png` })
await phone.context.close()

// Read-only infolist grid, not in card mode, uses the same scrolling table.
const entry = await open(900, 800, '/admin/orders/1')
const entryInfo = await entry.page.evaluate(() => {
  const root = document.querySelector('.fg-entry')
  const scroller = root?.querySelector('.fg-scroll')
  const tables = document.querySelectorAll('.fg-table').length

  if (!root || !scroller) return { missing: true, tables }

  return {
    tables,
    cards: root.classList.contains('fg-cards'),
    rowDisplay: getComputedStyle(root.querySelector('.fg-row')).display,
    scrollWidth: scroller.scrollWidth,
    clientWidth: scroller.clientWidth,
    bar: getComputedStyle(root.querySelector('.fg-xbar')).display !== 'none',
  }
})
check(!entryInfo.missing && entryInfo.tables === 1, `infolist: one grid table (${entryInfo.tables})`)
check(entryInfo.rowDisplay === 'table-row' && !entryInfo.cards, 'infolist: table, not cards')
check(entryInfo.scrollWidth > entryInfo.clientWidth, `infolist: horizontal scroll (${entryInfo.scrollWidth} > ${entryInfo.clientWidth})`)
check(entryInfo.bar, 'infolist: horizontal bar visible')
await entry.context.close()

check(errors.length === 0, errors.length ? `console errors:\n${errors.join('\n')}` : 'no new grid console errors')

await browser.close()

if (failures.length) {
  console.error(`\n${failures.length} failed`)
  process.exit(1)
}

console.log('\npassed')
