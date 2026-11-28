import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import FormField from './FormField.jsx'
import { DEFAULT_RESULT_LIMIT, filterOptions, moveActiveIndex } from '../utils/searchOptions.js'
import { floatingContainer, placeFloating } from '../utils/floatingPlacement.js'
import { ALL_VALUE, isAllSelected, multiSelectLabel, nextMultiSelectValues, optionValuesOf } from '../utils/multiSelect.js'

/** Design limit for the list height: min(18rem, 50vh), same as SearchableSelect. */
function menuMaxHeight() {
  const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16
  return Math.min(18 * rem, window.innerHeight * 0.5)
}

const describedBy = (id, error, help) =>
  [help && `${id}-help`, error && `${id}-error`].filter(Boolean).join(' ') || undefined

/**
 * Searchable multi-select (ARIA 1.2 combobox + listbox, aria-multiselectable).
 * Same look and portal placement as SearchableSelect, for filters and forms.
 *
 *   options      [{ value, label, keywords? }]
 *   value        string[] (or number[]) of selected option values
 *   onChange     (string[]) => void — always the option values, never the All sentinel
 *   allOption    { value?: string, label: string } — pinned first row that selects every option
 *   placeholder, clearable, limit, noResultsText, disabled, ariaLabel, labelHidden
 *   valueLabel   (ctx) => string shown when the list is closed
 *                ctx: { values, options, all }
 *   countLabel   (n) => string, used when 2+ options are selected (if valueLabel is not set)
 *
 * Clicking All selects every option. From All, clicking a name keeps only that
 * option; later clicks toggle. The list stays open. With allOption, unchecking
 * the last item snaps back to All so a filter is never empty. Clearing (×) also returns to All when allOption
 * is set, otherwise to []. Escape closes the list; typing filters the options.
 */
export default function MultiSelect({
  id,
  label,
  required,
  error,
  help,
  className,
  value,
  onChange,
  options,
  allOption,
  placeholder = 'Select…',
  disabled = false,
  clearable = true,
  limit = DEFAULT_RESULT_LIMIT,
  noResultsText = 'No results',
  ariaLabel,
  labelHidden = false,
  valueLabel,
  countLabel,
}) {
  const name = ariaLabel ?? (typeof label === 'string' ? label : undefined)
  const allValue = allOption ? String(allOption.value ?? ALL_VALUE) : null
  const allLabel = allOption?.label ?? 'All'
  const selectedValues = useMemo(() => (value ?? []).map((item) => String(item)), [value])
  const optionValues = useMemo(() => optionValuesOf(options), [options])
  const all = Boolean(allOption && isAllSelected(selectedValues, optionValues))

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

  const { items: matches, total } = useMemo(() => filterOptions(options, query, limit), [options, query, limit])
  const showAll = Boolean(allOption && (!query.trim() || String(allLabel).toLowerCase().includes(query.trim().toLowerCase())))
  const items = useMemo(() => (showAll ? [{ value: allValue, label: allLabel, all: true }, ...matches] : matches), [showAll, allValue, allLabel, matches])

  const closedLabel = valueLabel
    ? valueLabel({ values: selectedValues, options: options ?? [], all })
    : multiSelectLabel(selectedValues, options, { allOption: Boolean(allOption), allLabel, countLabel, placeholder })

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

  useLayoutEffect(() => {
    if (open && portalTarget) place()
  }, [open, portalTarget, items.length, total, place])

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
    setActive(showAll && all ? 0 : -1)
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

  function apply(next) {
    onChange(next.map(String))
  }

  function toggle(option) {
    apply(nextMultiSelectValues(selectedValues, option.value, optionValues, {
      allValue: allValue ?? ALL_VALUE,
      allOption: Boolean(allOption),
    }))
  }

  function clear() {
    apply(allOption ? optionValues.map(String) : [])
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
      case ' ':
      case 'Enter':
        if (open) {
          event.preventDefault()
          if (active >= 0 && items[active]) toggle(items[active])
        } else if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault()
          openList()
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

  const isOptionSelected = (option) => (option.all ? all : selectedValues.includes(String(option.value)))
  const showClear = clearable && !disabled && (allOption ? !all && selectedValues.length > 0 : selectedValues.length > 0)

  const menu = (
    <ul
      ref={menuRef}
      className={`searchable-select__menu searchable-select__menu--multiple${position?.placement === 'top' ? ' searchable-select__menu--up' : ''}`}
      id={listId}
      role="listbox"
      aria-label={name}
      aria-multiselectable="true"
      style={menuStyle}
      onMouseDown={(event) => event.preventDefault()}
    >
      {items.map((option, index) => (
        <li
          key={option.all ? `${id}-all` : String(option.value)}
          id={optionId(index)}
          role="option"
          aria-selected={isOptionSelected(option)}
          className={`searchable-select__option multi-select__option${option.all ? ' multi-select__option--all' : ''}${index === active ? ' is-active' : ''}`}
          onMouseMove={() => index !== active && setActive(index)}
          onClick={() => toggle(option)}
        >
          <span className="multi-select__check" aria-hidden="true" />
          <span className="multi-select__label">{option.label}</span>
        </li>
      ))}
      {matches.length === 0 && (
        <li className="searchable-select__empty" role="presentation">{noResultsText}</li>
      )}
      {total > matches.length && (
        <li className="searchable-select__more" role="presentation">
          Showing {matches.length} of {total}. Type to narrow the list.
        </li>
      )}
    </ul>
  )

  return (
    <FormField id={id} label={label} required={required} error={error} help={help} className={className} labelHidden={labelHidden}>
      <div className="searchable-select searchable-select--multiple" ref={wrapRef} onBlur={onBlur}>
        <div className="searchable-select__control" ref={controlRef}>
          <input
            ref={inputRef}
            id={id}
            type="text"
            role="combobox"
            className={`form-control searchable-select__input${error ? ' is-invalid' : ''}`}
            value={open ? query : closedLabel}
            placeholder={open && closedLabel ? closedLabel : placeholder}
            onChange={(event) => {
              if (!open) show()
              setQuery(event.target.value)
              setActive(event.target.value.trim() ? (showAll ? 1 : 0) : (showAll ? 0 : -1))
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
            {showClear && (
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
