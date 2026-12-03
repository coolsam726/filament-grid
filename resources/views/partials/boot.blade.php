{{--
    Critical boot CSS, emitted once per page with the first grid. It is INLINE on purpose: the grid
    stylesheet is lazy (x-load-css) and the markup is Alpine-driven (x-load), so for a moment the
    server-rendered markup exists without either. These rules must therefore not depend on them.

    - The root (and a notebook wrapping it, via :has) start hidden at a reserved height (`data-fg-booting`); the component
      removes the attribute once the stylesheet is applied and the first render is done, and the real
      stylesheet fades the grid in.
    - SVGs get a size so a slow stylesheet can never paint a raw, full-card icon. Zero specificity
      (`:where`), so the real stylesheet always wins.
    - The teleported overlay container stays out of the page until the grid is ready.
--}}
@once
    <style data-fg-boot>
        .fg-root[data-fg-booting] { visibility: hidden; opacity: 0; height: var(--fg-boot-h, 16rem); overflow: hidden; }
        .fg-notebook:has(.fg-root[data-fg-booting]) { visibility: hidden; opacity: 0; }
        .fg-notebook:has(.fg-root[data-fg-booting]) .fg-notebook-tabs { height: 2.375rem; overflow: hidden; }
        .fg-portal:not([data-fg-ready]) { display: none !important; }
        :where(.fg-root, .fg-portal) svg { width: 1rem; height: 1rem; flex-shrink: 0; }
        :where(.fg-root, .fg-portal) [x-cloak] { display: none !important; }
    </style>
@endonce
