// One horizontal scrollbar on a grid that overflows sideways.
// Usage: node one-scrollbar.mjs
import { chromium } from 'playwright'
import { homedir } from 'node:os'
import { mkdir } from 'node:fs/promises'
import { inflateSync } from 'node:zlib'
import { readFileSync } from 'node:fs'

const base = 'http://localhost:8000'
const out = `${import.meta.dirname}/screenshots`
await mkdir(out, { recursive: true })

const browser = await chromium.launch({
  executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome`,
})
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

function watch(page, label) {
  page.on('console', (message) => {
    if ((message.type() === 'error' || message.type() === 'warning') && !message.text().includes('filament-chrome-default.css') && !message.text().includes('404')) {
      errors.push(`[${label}] ${message.text()}`)
    }
  })
  page.on('pageerror', (error) => errors.push(`[${label}] pageerror ${error.message}`))
}

async function open(width, height, path, label) {
  const context = await browser.newContext({ storageState, viewport: { width, height } })
  const page = await context.newPage()
  watch(page, label)
  await page.goto(`${base}${path}`)
  await page.waitForSelector('.fg-row', { timeout: 20000 })
  await page.waitForFunction(() => !document.querySelector('.fg-root[data-fg-booting]'), null, { timeout: 20000 })
  await page.waitForTimeout(300)

  return { page, context }
}

// Custom bars plus a native horizontal scrollbar (overflow-x auto/scroll while the content is wider).
const barCount = () => Array.from(document.querySelectorAll('.fg-root')).map((root) => {
  const bars = []

  root.querySelectorAll('.fg-xbar, [role="scrollbar"]').forEach((el) => {
    if (el.classList.contains('fg-xbar-thumb')) return

    const cs = getComputedStyle(el)
    const box = el.getBoundingClientRect()

    if (cs.display === 'none' || cs.visibility === 'hidden' || Number(cs.opacity) === 0 || box.height < 2 || box.width < 40) return

    bars.push({
      kind: 'custom',
      selector: el.classList.contains('fg-xbar') ? '.fg-xbar' : `[role="${el.getAttribute('role')}"]`,
      h: Math.round(box.height),
      w: Math.round(box.width),
    })
  })

  root.querySelectorAll('*').forEach((el) => {
    const cs = getComputedStyle(el)
    const overflows = el.scrollWidth > el.clientWidth + 1
    const axis = ['auto', 'scroll', 'overlay'].includes(cs.overflowX)
    const gutter = el.offsetHeight - el.clientHeight

    if (overflows && axis && cs.scrollbarWidth !== 'none') {
      const selector = el.className ? `.${String(el.className).trim().split(/\s+/).join('.')}` : el.tagName.toLowerCase()
      bars.push({ kind: 'native', selector, overflowX: cs.overflowX, gutter, scrollbarWidth: cs.scrollbarWidth })
    } else if (gutter > 2 && (el.classList.contains('fg-scroll') || el.classList.contains('fg-frame'))) {
      bars.push({ kind: 'native-gutter', selector: `.${[...el.classList].join('.')}`, gutter })
    }
  })

  const scroller = root.querySelector('.fg-scroll')
  const scrollerStyle = scroller ? getComputedStyle(scroller) : null

  return {
    root: root.className,
    bars,
    overflowX: scrollerStyle?.overflowX ?? null,
    overflowY: scrollerStyle?.overflowY ?? null,
    scrollWidth: scroller?.scrollWidth ?? 0,
    clientWidth: scroller?.clientWidth ?? 0,
  }
})

function decodePNG(path) {
  const buf = readFileSync(path)
  let off = 8
  let width
  let height
  let colorType
  const idat = []

  while (off < buf.length) {
    const len = buf.readUInt32BE(off)
    off += 4
    const type = buf.toString('ascii', off, off + 4)
    off += 4
    const data = buf.subarray(off, off + len)
    off += len + 4

    if (type === 'IHDR') {
      width = data.readUInt32BE(0)
      height = data.readUInt32BE(4)
      colorType = data[9]
    } else if (type === 'IDAT') {
      idat.push(data)
    } else if (type === 'IEND') {
      break
    }
  }

  const raw = inflateSync(Buffer.concat(idat))
  const bpp = colorType === 6 ? 4 : 3
  const stride = width * bpp
  const rows = []
  let p = 0
  let prev = Buffer.alloc(stride)

  for (let y = 0; y < height; y++) {
    const filter = raw[p++]
    const row = Buffer.alloc(stride)

    for (let i = 0; i < stride; i++) {
      const x = raw[p++]
      const a = i >= bpp ? row[i - bpp] : 0
      const b = prev[i]
      const c = i >= bpp ? prev[i - bpp] : 0
      let v = x

      if (filter === 1) v = (x + a) & 255
      else if (filter === 2) v = (x + b) & 255
      else if (filter === 3) v = (x + Math.floor((a + b) / 2)) & 255
      else if (filter === 4) {
        const pA = Math.abs(b - c)
        const pB = Math.abs(a - c)
        const pC = Math.abs(a + b - 2 * c)
        const pr = pA <= pB && pA <= pC ? a : pB <= pC ? b : c
        v = (x + pr) & 255
      }

      row[i] = v
    }

    rows.push(row)
    prev = row
  }

  return { width, height, bpp, rows }
}

function grayBands(path) {
  const img = decodePNG(path)
  const mid = Math.floor(img.width / 2)
  const bands = []
  let start = null

  for (let y = Math.max(0, img.height - 36); y < img.height; y++) {
    const i = mid * img.bpp
    const r = img.rows[y][i]
    const g = img.rows[y][i + 1]
    const b = img.rows[y][i + 2]
    const gray = r < 220 && g < 220 && b < 230 && Math.abs(r - g) < 18

    if (gray && start === null) start = y

    if (!gray && start !== null) {
      bands.push(y - start)
      start = null
    }
  }

  if (start !== null) bands.push(img.height - start)

  return bands
}

// Order lines, narrow enough that the column floors overflow the frame.
const edit = await open(900, 900, '/admin/orders/1/edit', 'edit')
const editBars = await edit.page.evaluate(barCount)
const lines = editBars.find((grid) => grid.scrollWidth > grid.clientWidth + 1) ?? editBars[0]
console.log('edit grids', JSON.stringify(editBars))
check(lines.scrollWidth > lines.clientWidth, `edit: lines overflow (${lines.scrollWidth} > ${lines.clientWidth})`)
check(lines.overflowX === 'hidden' && lines.overflowY === 'auto', `edit: native horizontal bar is suppressed (${lines.overflowX} / ${lines.overflowY})`)
check(lines.bars.length === 1 && lines.bars[0].kind === 'custom' && lines.bars[0].selector === '.fg-xbar', `edit: one horizontal bar (${JSON.stringify(lines.bars)})`)

const frame = edit.page.locator('.fg-root').filter({ has: edit.page.locator('.fg-xbar') }).first().locator('.fg-frame')
await frame.screenshot({ path: `${out}/one-scrollbar.png` })
const bands = grayBands(`${out}/one-scrollbar.png`)
check(bands.length === 1 && bands[0] >= 4 && bands[0] <= 10, `edit: screenshot shows one bar (${bands.join(', ') || 'none'}px)`)

const before = await edit.page.evaluate(() => {
  const scroller = document.querySelector('.fg-root .fg-scroll')
  const cell = scroller.querySelector('.fg-row [data-fg-cell]')

  return { scrollLeft: scroller.scrollLeft, left: cell.getBoundingClientRect().left, name: cell.dataset.fgCell }
})
const bar = await edit.page.locator('.fg-root .fg-xbar').first().boundingBox()
await edit.page.mouse.move(bar.x + 12, bar.y + bar.height / 2)
await edit.page.mouse.down()
await edit.page.mouse.move(bar.x + bar.width - 12, bar.y + bar.height / 2, { steps: 12 })
await edit.page.mouse.up()
await edit.page.waitForTimeout(100)
const after = await edit.page.evaluate(() => {
  const scroller = document.querySelector('.fg-root .fg-scroll')
  const cell = scroller.querySelector('.fg-row [data-fg-cell]')

  return { scrollLeft: scroller.scrollLeft, left: cell.getBoundingClientRect().left }
})
check(after.scrollLeft > before.scrollLeft + 8, `edit: dragging .fg-xbar scrolls (${before.scrollLeft} -> ${after.scrollLeft})`)
check(before.left - after.left > 8, `edit: ${before.name} column moved ${Math.round(before.left - after.left)}px`)

const wheeled = await edit.page.evaluate(() => {
  const scroller = document.querySelector('.fg-root .fg-scroll')
  const start = scroller.scrollLeft
  scroller.dispatchEvent(new WheelEvent('wheel', { deltaX: -80, deltaY: 0, bubbles: true, cancelable: true }))

  return { start, end: scroller.scrollLeft }
})
check(wheeled.end < wheeled.start - 8, `edit: horizontal wheel still scrolls (${wheeled.start} -> ${wheeled.end})`)
await edit.context.close()

// Orders list at 900px.
const list = await open(900, 800, '/admin/orders', 'orders-900')
const listBars = await list.page.evaluate(barCount)
console.log('orders grids', JSON.stringify(listBars))
check(listBars.length === 1, `900: one grid (${listBars.length})`)
const orders = listBars[0]
check(orders.scrollWidth > orders.clientWidth, `900: overflows (${orders.scrollWidth} > ${orders.clientWidth})`)
check(orders.bars.length === 1 && orders.bars[0].selector === '.fg-xbar', `900: one horizontal bar (${JSON.stringify(orders.bars)})`)
const listBefore = await list.page.evaluate(() => document.querySelector('.fg-page .fg-scroll').scrollLeft)
const listBar = await list.page.locator('.fg-page .fg-xbar').boundingBox()
await list.page.mouse.move(listBar.x + 16, listBar.y + listBar.height / 2)
await list.page.mouse.down()
await list.page.mouse.move(listBar.x + listBar.width - 16, listBar.y + listBar.height / 2, { steps: 10 })
await list.page.mouse.up()
const listAfter = await list.page.evaluate(() => {
  const scroller = document.querySelector('.fg-page .fg-scroll')
  const header = scroller.querySelector('th[data-fg-column]')

  return { scrollLeft: scroller.scrollLeft, header: header?.dataset.fgColumn }
})
check(listBefore !== listAfter.scrollLeft, `900: bar scrollLeft ${listBefore} -> ${listAfter.scrollLeft}`)
await list.context.close()

// Vertical scrolling still works when the list is taller than the frame.
const tall = await open(900, 520, '/admin/orders', 'orders-vertical')
const vertical = await tall.page.evaluate(() => {
  const scroller = document.querySelector('.fg-page .fg-scroll')
  const style = getComputedStyle(scroller)

  return {
    overflowY: style.overflowY,
    scrollHeight: scroller.scrollHeight,
    clientHeight: scroller.clientHeight,
  }
})
check(vertical.overflowY === 'auto', `vertical: overflow-y is ${vertical.overflowY}`)

if (vertical.scrollHeight > vertical.clientHeight + 4) {
  const box = await tall.page.locator('.fg-page .fg-scroll').boundingBox()
  await tall.page.mouse.move(box.x + 40, box.y + 80)
  await tall.page.mouse.wheel(0, 240)
  await tall.page.waitForTimeout(150)
  const top = await tall.page.evaluate(() => document.querySelector('.fg-page .fg-scroll').scrollTop)
  check(top > 8, `vertical: wheel moves rows (${top}px)`)
} else {
  check(false, `vertical: grid did not overflow (${vertical.scrollHeight} <= ${vertical.clientHeight})`)
}

await tall.context.close()

check(errors.length === 0, errors.length ? `console errors:\n${errors.join('\n')}` : 'no new grid console errors')

await browser.close()

if (failures.length) {
  console.error(`\n${failures.length} failed`)
  process.exit(1)
}

console.log('\npassed')
