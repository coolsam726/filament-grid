// Usage: node boot.mjs [prefix] [delayMs]
//
// Proves the grid never paints its raw, unstyled markup while its CSS / JS are still loading.
// Every request for filament-grid.css / filament-grid.js is delayed (default 2500ms), and the page
// is screenshotted at ~100ms, ~800ms, ~1600ms (all before the delayed assets land) and after load,
// for the three mounts (Orders list, order edit GridField, order view GridEntry) plus a client-side
// (Livewire `wire:navigate`) visit and a link-click visit from the dashboard.
//
// Saves screenshots/<prefix>-<scenario>-<frame>.png and screenshots/<prefix>-metrics.json.
// Exits non-zero when an early frame shows a visible giant SVG / raw toolbar, when the reveal moves
// the page by more than a few px, or when the grid logs a console error.
import { chromium } from 'playwright'
import { homedir } from 'node:os'
import { writeFileSync } from 'node:fs'

const prefix = process.argv[2] || 'boot'
const delay = Number(process.argv[3] || 2500)
const base = 'http://localhost:8000'
const out = `${import.meta.dirname}/screenshots`
const browser = await chromium.launch({ executablePath: `${homedir()}/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` })

// Log in once and reuse the session everywhere.
const loginCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
const loginPage = await loginCtx.newPage()
await loginPage.goto(`${base}/admin/login`)
await loginPage.fill('input[type=email]', 'admin@example.com')
await loginPage.fill('input[type=password]', 'password')
await loginPage.click('button[type=submit]')
await loginPage.waitForURL(/\/admin(?!\/login)/)
const storageState = await loginCtx.storageState()
await loginCtx.close()

const failures = []
const metrics = {}
const consoleErrors = []

// In-page probe: what could the user see right now?
const probe = () => {
  const roots = [...document.querySelectorAll('.fg-root')]
  const visible = (el) => {
    for (let node = el; node && node !== document.documentElement; node = node.parentElement) {
      const cs = getComputedStyle(node)
      if (cs.display === 'none' || cs.visibility === 'hidden' || Number(cs.opacity) === 0) return false
    }
    return true
  }
  const bigSvgs = [...document.querySelectorAll('.fg-root svg, .fg-portal svg, .fg-notebook svg')]
    .filter((svg) => visible(svg))
    .map((svg) => svg.getBoundingClientRect())
    .filter((r) => r.width > 32 || r.height > 32)
  const nb = document.querySelector('.fg-notebook')
  const first = roots[0]
  const box = (first?.closest('.fg-notebook') || first)?.getBoundingClientRect()

  return {
    roots: roots.length,
    booting: roots.filter((r) => r.hasAttribute('data-fg-booting')).length,
    rootsVisible: roots.filter((r) => visible(r)).length,
    notebookVisible: nb ? visible(nb) : null,
    bigSvgs: bigSvgs.length,
    reservedHeight: box ? Math.round(box.height) : null,
    portals: document.querySelectorAll('.fg-portal').length,
    portalsVisible: [...document.querySelectorAll('.fg-portal')].filter((p) => visible(p) && p.getBoundingClientRect().height > 0).length,
  }
}

const finalBox = () => {
  const root = document.querySelector('.fg-root')
  const outer = root?.closest('.fg-notebook') || root
  const r = outer?.getBoundingClientRect()
  const below = outer?.nextElementSibling?.getBoundingClientRect()
  return r ? { x: Math.round(r.x), y: Math.round(r.y + scrollY), w: Math.round(r.width), h: Math.round(r.height), belowTop: below ? Math.round(below.top + scrollY) : null } : null
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

async function newPage() {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, storageState })
  const page = await ctx.newPage()
  const t0 = { value: 0 }
  await page.route(/filament-grid\.(css|js)/, async (route) => {
    await sleep(delay)
    await route.continue()
  })
  page.on('console', (m) => {
    if (m.type() === 'error') consoleErrors.push(`[${m.type()}] ${m.text()}`)
  })
  page.on('pageerror', (e) => consoleErrors.push(`[pageerror] ${e.message}`))
  await page.addInitScript(() => {
    window.__shifts = []
    new PerformanceObserver((list) => {
      for (const entry of list.getEntries()) {
        if (entry.hadRecentInput) continue
        const nodes = (entry.sources || []).map((s) => s.node?.className?.toString?.().slice(0, 60) || s.node?.nodeName)
        window.__shifts.push({ value: entry.value, t: Math.round(entry.startTime), nodes })
      }
    }).observe({ type: 'layout-shift', buffered: true })
  })
  return { ctx, page, t0 }
}

async function frame(page, scenario, label, start) {
  const wait = label === 'late' || label === 'loaded' ? 0 : start.at - (Date.now() - start.t)
  if (wait > 0) await sleep(wait)
  const state = await page.evaluate(probe).catch(() => ({ error: 'no document yet' }))
  await page.screenshot({ path: `${out}/${prefix}-${scenario}-${label}.png` }).catch(() => {})
  metrics[scenario] ??= {}
  metrics[scenario][label] = state
  if (state.bigSvgs > 0) failures.push(`${scenario}/${label}: ${state.bigSvgs} giant visible SVG(s)`)
  if (state.rootsVisible > 0 && label !== 'loaded') failures.push(`${scenario}/${label}: ${state.rootsVisible} grid root(s) visible before assets loaded`)
  if (state.notebookVisible && label !== 'loaded') failures.push(`${scenario}/${label}: notebook chrome visible before assets loaded`)
  if (state.portalsVisible > 0) failures.push(`${scenario}/${label}: teleported portal visible`)
}

async function settle(page, scenario, t) {
  await page.waitForSelector('.fg-row, .fg-empty, .fg-table tbody tr', { timeout: delay + 15000 }).catch(() => {})
  // Settled = no booting root left AND the grid stylesheet is really applied (--fg-font-size comes from it).
  await page.waitForFunction(() => {
    const root = document.querySelector('.fg-root')
    return root && !root.hasAttribute('data-fg-booting') && getComputedStyle(root).getPropertyValue('--fg-font-size').trim() !== ''
  }, null, { timeout: delay + 15000 }).catch(() => {})
  await sleep(600)
  metrics[scenario].loaded = await page.evaluate(probe)
  metrics[scenario].final = await page.evaluate(finalBox)
  metrics[scenario].shifts = await page.evaluate(() => window.__shifts)
  metrics[scenario].revealMs = Date.now() - t
  await page.screenshot({ path: `${out}/${prefix}-${scenario}-loaded.png` })
}

const pages = {
  orders: '/admin/orders',
  edit: '/admin/orders/1/edit',
  view: '/admin/orders/1',
}

for (const [scenario, path] of Object.entries(pages)) {
  const { ctx, page } = await newPage()
  metrics[scenario] = {}
  const t = Date.now()
  page.goto(`${base}${path}`, { waitUntil: 'commit' }).catch(() => {})
  const start = { t, at: 0 }
  for (const [label, at] of [['100ms', 100], ['800ms', 800], ['1600ms', 1600]]) {
    start.at = at
    await frame(page, scenario, label, start)
  }
  await settle(page, scenario, t)
  await ctx.close()
}

// Client-side navigation from the dashboard to the grid page (Livewire wire:navigate), with the same delay.
for (const mode of ['navigate', 'click']) {
  const scenario = `spa-${mode}`
  const { ctx, page } = await newPage()
  metrics[scenario] = {}
  await page.goto(`${base}/admin`, { waitUntil: 'load' })
  await page.waitForFunction(() => window.Livewire, null, { timeout: 15000 })
  const t = Date.now()
  if (mode === 'navigate') {
    await page.evaluate(() => window.Livewire.navigate('/admin/orders'))
  } else {
    await page.locator('a[href$="/admin/orders"]').first().click({ noWaitAfter: true })
  }
  const start = { t, at: 0 }
  for (const [label, at] of [['100ms', 100], ['800ms', 800], ['1600ms', 1600]]) {
    start.at = at
    await frame(page, scenario, label, start)
  }
  await settle(page, scenario, t)
  await ctx.close()
}

// Reveal must not move the page: reserved box vs the final grid box.
for (const [scenario, m] of Object.entries(metrics)) {
  const reserved = m['1600ms']?.reservedHeight
  const final = m.final?.h
  if (reserved != null && final != null) {
    m.shiftPx = Math.abs(final - reserved)
    if (m.shiftPx > 8) failures.push(`${scenario}: reserved ${reserved}px vs final ${final}px (shift ${m.shiftPx}px)`)
  }
  if (m.loaded?.booting) failures.push(`${scenario}: still booting after load`)
}

const gridErrors = consoleErrors.filter((e) => !/filament-chrome-default\.css|Failed to load resource/.test(e))
metrics.consoleErrors = consoleErrors
writeFileSync(`${out}/${prefix}-metrics.json`, JSON.stringify(metrics, null, 2))
console.log(JSON.stringify(metrics, null, 1))
console.log('grid console errors:', gridErrors.length ? gridErrors.join('\n') : 'none')
console.log(failures.length ? `FAIL\n${failures.join('\n')}` : 'PASS: no raw grid painted before assets loaded')
await browser.close()
process.exit(failures.length || gridErrors.length ? 1 : 0)
