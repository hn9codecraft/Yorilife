import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import FormField from './FormField.jsx'
import { DEFAULT_RESULT_LIMIT, filterOptions, moveActiveIndex } from '../utils/searchOptions.js'
import { floatingContainer, placeFloating } from '../utils/floatingPlacement.js'

/** Design limit for the list height: min(18rem, 50vh), same as before the portal. */
function menuMaxHeight() {
  const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16
  return Math.min(18 * rem, window.innerHeight * 0.5)
}

const describedBy = (id, error, help) =>
  [help && `${id}-help`, error && `${id}-error`].filter(Boolean).join(' ') || undefined

/**
 * Searchable dropdown for long lists (ARIA 1.2 combobox + listbox).
 * Same props as SelectField, plus:
 *   options      [{ value, label, keywords? }] — keywords are searched but not shown (e.g. a code)
 *   placeholder  text shown when nothing is chosen
 *   clearable    show a clear (×) button when a value is chosen (default true)
 *   limit        how many matches to render at once (default 100); type to narrow
 *   noResultsText, missingLabel (shown when the saved value is not in options)
 *   ariaLabel    plain-text name for the list and clear button when `label` is JSX
 *   labelHidden  keep the label for screen readers only (toolbars)
 * Keyboard: type to filter, ↑/↓ to move, Enter to choose, Escape to close, Tab to leave.
 * The open list is portalled (into the enclosing modal, else <body>) with
 * position: fixed, so a scrolling modal body or a card never clips it; it opens
 * upward when there is no room below and follows the input on scroll/resize.
 */
export default function SearchableSelect({
  id,
  label,
  required,
  error,
  help,
  className,
  value,
  onChange,
  options,
  placeholder = 'Select…',
  disabled = false,
  clearable = true,
  limit = DEFAULT_RESULT_LIMIT,
  noResultsText = 'No results',
  missingLabel = 'No longer listed',
  ariaLabel,
  labelHidden = false,
}) {
  const name = ariaLabel ?? (typeof label === 'string' ? label : undefined)
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [active, setActive] = useState(-1)
  const inputRef = useRef(null)
  const wrapRef = useRef(null)
  const openRef = useRef(false)
  const controlRef = useRef(null)
  const menuRef = useRef(null)
  const [position, setPosition] = useState(null)
  const [portalTarget, setPortalTarget] = useState(null)
  const listId = `${id}-listbox`
  const optionId = (index) => `${id}-option-${index}`

  const current = value === null || value === undefined ? '' : String(value)
  const selected = useMemo(
    () => (current ? (options ?? []).find((option) => String(option.value) === current) : null),
    [options, current],
  )
  const selectedLabel = current ? (selected?.label ?? missingLabel) : ''
  const { items, total } = useMemo(() => filterOptions(options, query, limit), [options, query, limit])

  // Escape must close the list without closing a surrounding Bootstrap modal,
  // which listens on a parent element before React sees the event. Stopping
  // the event here also keeps it from React's onKeyDown, so close the list here.
  const closeRef = useRef(null)
  useEffect(() => {
    closeRef.current = close
  })

  useEffect(() => {
    const input = inputRef.current
    if (!input) return undefined
    const stop = (event) => {
      if (event.key !== 'Escape' || !openRef.current) return
      event.stopPropagation()
      event.preventDefault()
      closeRef.current?.()
    }
    input.addEventListener('keydown', stop)
    return () => input.removeEventListener('keydown', stop)
  }, [])

  useEffect(() => {
    openRef.current = open
  }, [open])

  // Keep the active option in view by scrolling the list only (scrollIntoView
  // would also scroll the modal or page behind the fixed list).
  useEffect(() => {
    const menu = menuRef.current
    if (!open || active < 0 || !menu) return
    const option = document.getElementById(optionId(active))
    if (!option || !menu.contains(option)) return
    if (option.offsetTop < menu.scrollTop) menu.scrollTop = option.offsetTop
    else if (option.offsetTop + option.offsetHeight > menu.scrollTop + menu.clientHeight) {
      menu.scrollTop = option.offsetTop + option.offsetHeight - menu.clientHeight
    }
  })

  const place = useCallback(() => {
    const control = controlRef.current
    const menu = menuRef.current
    if (!control || !menu) return
    const rect = control.getBoundingClientRect()
    setPosition(placeFloating({
      trigger: rect,
      viewport: { width: document.documentElement.clientWidth || window.innerWidth, height: window.innerHeight },
      contentHeight: menu.scrollHeight,
      maxHeight: menuMaxHeight(),
    }))
  }, [])

  // Measure before paint so the list never flashes in the wrong place.
  useLayoutEffect(() => {
    if (open && portalTarget) place()
  }, [open, portalTarget, items.length, total, place])

  // Follow the input while anything scrolls (capture: any ancestor, e.g. a
  // modal body) or the window resizes. If the input scrolls out of its
  // scrolling container the list closes, like a native select.
  useEffect(() => {
    if (!open) return undefined
    const onScroll = (event) => {
      const target = event.target
      if (menuRef.current && target instanceof Node && menuRef.current.contains(target)) return
      if (target instanceof Element && target.contains(controlRef.current)) {
        const box = target.getBoundingClientRect()
        const rect = controlRef.current.getBoundingClientRect()
        if (rect.bottom <= box.top || rect.top >= box.bottom) {
          close()
          return
        }
      }
      place()
    }
    window.addEventListener('scroll', onScroll, true)
    window.addEventListener('resize', place)
    return () => {
      window.removeEventListener('scroll', onScroll, true)
      window.removeEventListener('resize', place)
    }
  }, [open, place])

  // Close on a press outside the field and its (portalled) list.
  useEffect(() => {
    if (!open) return undefined
    const onPointerDown = (event) => {
      const target = event.target
      if (wrapRef.current?.contains(target) || menuRef.current?.contains(target)) return
      close()
    }
    document.addEventListener('pointerdown', onPointerDown, true)
    return () => document.removeEventListener('pointerdown', onPointerDown, true)
  }, [open])

  function openList() {
    if (disabled || open) return
    setQuery('')
    const index = selected ? filterOptions(options, '', limit).items.findIndex((option) => String(option.value) === current) : -1
    setActive(index)
    show()
  }

  function show() {
    setPortalTarget(floatingContainer(controlRef.current))
    setOpen(true)
  }

  function close() {
    setOpen(false)
    setPosition(null)
    setQuery('')
    setActive(-1)
  }

  function choose(option) {
    onChange(String(option.value))
    close()
  }

  function clear() {
    onChange('')
    close()
    inputRef.current?.focus()
  }

  function onKeyDown(event) {
    if (disabled) return
    switch (event.key) {
      case 'ArrowDown':
      case 'ArrowUp': {
        event.preventDefault()
        const delta = event.key === 'ArrowDown' ? 1 : -1
        if (!open) {
          openList()
          return
        }
        setActive((index) => moveActiveIndex(index, delta, items.length))
        return
      }
      case 'Home':
      case 'End':
        if (open && items.length) {
          event.preventDefault()
          setActive(event.key === 'Home' ? 0 : items.length - 1)
        }
        return
      case 'Enter':
        if (open) {
          event.preventDefault()
          if (active >= 0 && items[active]) choose(items[active])
        }
        return
      case 'Escape':
        if (open) {
          event.preventDefault()
          close()
        }
        return
      case 'Tab':
        if (open) close()
        return
      default:
    }
  }

  function onBlur(event) {
    const next = event.relatedTarget
    if (!wrapRef.current?.contains(next) && !menuRef.current?.contains(next)) close()
  }

  const menuStyle = position
    ? {
        top: position.top,
        bottom: position.bottom,
        left: position.left,
        width: position.width,
        maxHeight: position.maxHeight,
      }
    : { visibility: 'hidden' }

  // onMouseDown: keep focus in the input when the list (or its scrollbar) is pressed.
  const menu = (
    <ul
      ref={menuRef}
      className={`searchable-select__menu${position?.placement === 'top' ? ' searchable-select__menu--up' : ''}`}
      id={listId}
      role="listbox"
      aria-label={name}
      style={menuStyle}
      onMouseDown={(event) => event.preventDefault()}
    >
      {items.map((option, index) => (
        <li
          key={option.value}
          id={optionId(index)}
          role="option"
          aria-selected={String(option.value) === current}
          className={`searchable-select__option${index === active ? ' is-active' : ''}`}
          onMouseMove={() => index !== active && setActive(index)}
          onClick={() => choose(option)}
        >
          {option.label}
        </li>
      ))}
      {items.length === 0 && (
        <li className="searchable-select__empty" role="presentation">{noResultsText}</li>
      )}
      {total > items.length && (
        <li className="searchable-select__more" role="presentation">
          Showing {items.length} of {total}. Type to narrow the list.
        </li>
      )}
    </ul>
  )

  return (
    <FormField id={id} label={label} required={required} error={error} help={help} className={className} labelHidden={labelHidden}>
      <div className={`searchable-select${clearable && current && !disabled ? ' searchable-select--clearable' : ''}`} ref={wrapRef} onBlur={onBlur}>
        <div className="searchable-select__control" ref={controlRef}>
          <input
            ref={inputRef}
            id={id}
            type="text"
            role="combobox"
            className={`form-control searchable-select__input${error ? ' is-invalid' : ''}`}
            value={open ? query : selectedLabel}
            placeholder={open && selectedLabel ? selectedLabel : placeholder}
            onChange={(event) => {
              if (!open) show()
              setQuery(event.target.value)
              setActive(event.target.value.trim() ? 0 : -1)
            }}
            onClick={openList}
            onKeyDown={onKeyDown}
            disabled={disabled}
            autoComplete="off"
            spellCheck={false}
            aria-autocomplete="list"
            aria-expanded={open}
            aria-controls={listId}
            aria-haspopup="listbox"
            aria-activedescendant={open && active >= 0 ? optionId(active) : undefined}
            aria-invalid={error ? 'true' : undefined}
            aria-describedby={describedBy(id, error, help)}
            aria-required={required || undefined}
          />
          <div className="searchable-select__actions">
            {clearable && current && !disabled && (
              <button type="button" className="searchable-select__clear" aria-label={`Clear ${name ?? 'selection'}`} onClick={clear}>
                <i className="bi bi-x-lg" aria-hidden="true" />
              </button>
            )}
            <button
              type="button"
              className="searchable-select__caret"
              tabIndex={-1}
              aria-hidden="true"
              disabled={disabled}
              onMouseDown={(event) => event.preventDefault()}
              onClick={() => {
                if (open) close()
                else {
                  inputRef.current?.focus()
                  openList()
                }
              }}
            >
              <i className={`bi ${open ? 'bi-chevron-up' : 'bi-chevron-down'}`} aria-hidden="true" />
            </button>
          </div>
        </div>
        {open && portalTarget && createPortal(menu, portalTarget)}
      </div>
    </FormField>
  )
}