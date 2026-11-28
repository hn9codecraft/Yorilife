import { useEffect, useId, useRef, useState } from 'react'

/**
 * Standard tabs: a bordered panel with a row of tabs attached to its top edge, then the tab content. The row scrolls sideways when
 * it is too long, and works from the keyboard (Tab to the active tab, then
 * Left / Right / Home / End move between tabs, Enter or Space selects).
 * Fade edges appear when more tabs sit under either end. The active tab scrolls
 * into view without jumping the row further than needed (`inline: nearest`).
 *
 *   <Tabs label="Stockists" tabs={[{ value: 'all', label: 'All stockists' }, ...]} value={tab} onChange={setTab}>
 *     panel content
 *   </Tabs>
 *
 * tabs: [{ value, label }]. `value` is the selected tab's value (controlled).
 */
export default function Tabs({ label, tabs, value, onChange, children, className = '' }) {
  const base = useId()
  const listRef = useRef(null)
  const [overflow, setOverflow] = useState({ start: false, end: false })
  const idOf = (tabValue, part) => `${base}-${String(tabValue)}-${part}`

  function updateOverflow() {
    const box = listRef.current
    if (!box) return
    const max = box.scrollWidth - box.clientWidth
    const start = box.scrollLeft > 1
    const end = max - box.scrollLeft > 1
    setOverflow((current) => (current.start === start && current.end === end ? current : { start, end }))
  }

  function scrollTabIntoView(button) {
    const box = listRef.current
    if (!button || !box) return
    const boxRect = box.getBoundingClientRect()
    const tabRect = button.getBoundingClientRect()
    const pad = 16
    if (tabRect.left < boxRect.left + pad) {
      box.scrollLeft += tabRect.left - boxRect.left - pad
    } else if (tabRect.right > boxRect.right - pad) {
      box.scrollLeft += tabRect.right - boxRect.right + pad
    }
  }

  useEffect(() => {
    const box = listRef.current
    if (!box) return
    scrollTabIntoView(box.querySelector('[role="tab"][aria-selected="true"]'))
    updateOverflow()
    const frame = requestAnimationFrame(updateOverflow)
    box.addEventListener('scroll', updateOverflow, { passive: true })
    const observer = new ResizeObserver(updateOverflow)
    observer.observe(box)
    return () => {
      cancelAnimationFrame(frame)
      box.removeEventListener('scroll', updateOverflow)
      observer.disconnect()
    }
  }, [value, tabs])

  function onKeyDown(event) {
    const keys = ['ArrowRight', 'ArrowLeft', 'Home', 'End']
    if (!keys.includes(event.key)) return
    const buttons = [...listRef.current.querySelectorAll('[role="tab"]')]
    const current = buttons.indexOf(document.activeElement)
    if (current === -1) return
    event.preventDefault()
    let next = current
    if (event.key === 'ArrowRight') next = (current + 1) % buttons.length
    if (event.key === 'ArrowLeft') next = (current - 1 + buttons.length) % buttons.length
    if (event.key === 'Home') next = 0
    if (event.key === 'End') next = buttons.length - 1
    buttons[next].focus()
    scrollTabIntoView(buttons[next])
  }

  const scrollerClass = [
    'tabs__scroller',
    overflow.start && 'is-scrolled-start',
    overflow.end && 'has-more-end',
  ].filter(Boolean).join(' ')

  return (
    <div className={`tabs panel${className ? ` ${className}` : ''}`}>
      <div className={scrollerClass}>
        <div ref={listRef} className="tabs__list" role="tablist" aria-label={label} onKeyDown={onKeyDown}>
          {tabs.map((tab) => {
            const selected = tab.value === value
            return (
              <button
                key={tab.value}
                type="button"
                role="tab"
                id={idOf(tab.value, 'tab')}
                aria-controls={selected ? idOf(value, 'panel') : undefined}
                aria-selected={selected}
                tabIndex={selected ? 0 : -1}
                className="tabs__tab"
                onClick={() => onChange(tab.value)}
              >
                {tab.label}
              </button>
            )
          })}
        </div>
      </div>
      <div id={idOf(value, 'panel')} className="tabs__panel" role="tabpanel" aria-labelledby={idOf(value, 'tab')}>
        {children}
      </div>
    </div>
  )
}
