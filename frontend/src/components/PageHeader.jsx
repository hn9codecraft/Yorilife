import Breadcrumbs from './Breadcrumbs.jsx'

// Standard page heading: optional breadcrumb, title, subtitle and action buttons.
// The heading is the first panel of every page (.panel, theme.css), so a page reads as separate panels.
export default function PageHeader({ title, subtitle, breadcrumbs = [], actions }) {
  return (
    <header className="page-header panel">
      <div className="min-w-0">
        <Breadcrumbs items={breadcrumbs} />
        <h1 className="page-header__title">{title}</h1>
        {subtitle && <p className="page-header__subtitle">{subtitle}</p>}
      </div>
      {actions && <div className="page-header__actions">{actions}</div>}
    </header>
  )
}