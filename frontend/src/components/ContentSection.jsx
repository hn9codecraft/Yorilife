/**
 * A titled panel of a page (e.g. Dashboard "Sales performance"): an h2,
 * optional muted note and optional actions on the right, then the content.
 * No icon next to the heading. Styles: theme.css "Content sections".
 *
 *   <ContentSection title="Alerts" note="Licences, stockists and missing entries">…</ContentSection>
 */
export default function ContentSection({ title, note, actions, children, className = '', id }) {
  const headingId = id ? `${id}-title` : undefined
  return (
    <section className={`content-section panel${className ? ` ${className}` : ''}`} aria-labelledby={headingId} id={id}>
      <div className="content-section__header">
        <div className="min-w-0">
          <h2 className="content-section__title" id={headingId}>{title}</h2>
          {note && <p className="content-section__note">{note}</p>}
        </div>
        {actions && <div className="content-section__actions">{actions}</div>}
      </div>
      {children}
    </section>
  )
}

/** Responsive grid of cards inside a section. columns: 2 or 3 at wide widths; one column on phones. */
export function CardGrid({ columns = 2, children, className = '' }) {
  return <div className={`card-grid card-grid--${columns}${className ? ` ${className}` : ''}`}>{children}</div>
}
