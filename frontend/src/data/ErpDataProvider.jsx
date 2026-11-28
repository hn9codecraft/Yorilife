import { useCallback, useEffect, useMemo, useState } from 'react'
import { api } from '../api/client.js'
import { ErpDataContext } from './ErpDataContext.js'
import { initialErpState } from './erpReducer.js'

function applyPayload(data) {
  return {
    ...initialErpState,
    ...data,
    masterSheet: data.masterSheet && !Array.isArray(data.masterSheet) ? data.masterSheet : {},
    financialYears: data.financialYears ?? [],
    locations: data.locations ?? [],
    status: 'ready',
    error: null,
  }
}

/**
 * Business records from the PHP API. Screens still read { state, actions }.
 * A reload and a later sign-in both load the same saved rows.
 */
export default function ErpDataProvider({ children }) {
  const [state, setState] = useState({ ...initialErpState, financialYears: [], status: 'loading', error: null })

  const refresh = useCallback(async () => {
    const data = await api('/api/erp')
    setState(applyPayload(data))
  }, [])

  const load = useCallback(async () => {
    setState((current) => ({ ...current, status: 'loading', error: null }))
    try {
      await refresh()
    } catch (error) {
      setState((current) => ({ ...current, status: 'error', error }))
    }
  }, [refresh])

  useEffect(() => {
    let cancelled = false
    api('/api/erp')
      .then((data) => {
        if (!cancelled) setState(applyPayload(data))
      })
      .catch((error) => {
        if (!cancelled) setState((current) => ({ ...current, status: 'error', error }))
      })
    return () => {
      cancelled = true
    }
  }, [])

  const actions = useMemo(() => {
    const save = async (path, method, body) => {
      await api(path, { method, body })
      await refresh()
    }

    return {
      reload: load,

      saveRecord(collection, values) {
        if (collection === 'locations') {
          const body = { name: values.name, code: values.code }
          return values.id ? save(`/api/locations/${values.id}`, 'PATCH', body) : save('/api/locations', 'POST', body)
        }
        if (collection === 'stockists') {
          const body = {
            name: values.name,
            code: values.code ?? '',
            locationHeadquartersId: values.locationHeadquartersId ?? null,
            assignedEmployeeId: values.assignedEmployeeId ?? null,
            address: values.address ?? '',
            pincode: values.pincode ?? '',
            phone: values.phone ?? '',
            email: values.email ?? '',
            drugLicence20bNo: values.drugLicence20bNo ?? '',
            drugLicence20bValidUpto: values.drugLicence20bValidUpto ?? null,
            drugLicence21bNo: values.drugLicence21bNo ?? '',
            drugLicence21bValidUpto: values.drugLicence21bValidUpto ?? null,
            foodLicenceNo: values.foodLicenceNo ?? '',
            foodLicenceValidUpto: values.foodLicenceValidUpto ?? null,
            fssaiLicenceNo: values.fssaiLicenceNo ?? '',
            fssaiLicenceValidUpto: values.fssaiLicenceValidUpto ?? null,
          }
          return values.id ? save(`/api/stockists/${values.id}`, 'PATCH', body) : save('/api/stockists', 'POST', body)
        }
        if (collection === 'terms') {
          if (values.id) {
            const body = {
              name: values.name,
              description: values.description ?? '',
              status: values.status ?? 'active',
            }
            if (values.parentId !== undefined) body.parentId = values.parentId || null
            return save(`/api/catalogue-terms/${values.id}`, 'PATCH', body)
          }
          const body = {
            name: values.name,
            kind: values.kind,
            description: values.description ?? '',
            status: values.status ?? 'active',
          }
          if (values.kind === 'category') body.parentId = values.parentId || null
          return save('/api/catalogue-terms', 'POST', body)
        }
        return Promise.reject(new Error('This record cannot be saved here.'))
      },

      deleteLocation(id) {
        return save(`/api/locations/${id}/delete`, 'POST', {})
      },

      createLocationHeadquarters(values) {
        // The Headquarter List form sends only state + name. Optional fields are sent
        // only when given, so stored code/address/contact values are kept on edit.
        const body = { locationId: values.locationId, name: values.name }
        ;['code', 'address', 'pincode', 'phone', 'email'].forEach((key) => {
          if (values[key] !== undefined) body[key] = values[key]
        })
        return values.id
          ? save(`/api/location-headquarters/${values.id}`, 'PATCH', body)
          : save('/api/location-headquarters', 'POST', body)
      },

      deleteLocationHeadquarters(id) {
        return save(`/api/location-headquarters/${id}/delete`, 'POST', {})
      },

      deleteStockist(id) {
        return save(`/api/stockists/${id}/delete`, 'POST', {})
      },

      async deleteMany(resource, ids) {
        const paths = {
          stockists: (id) => `/api/stockists/${id}/delete`,
          locations: (id) => `/api/locations/${id}/delete`,
          locationHeadquarters: (id) => `/api/location-headquarters/${id}/delete`,
          terms: (id) => `/api/catalogue-terms/${id}/delete`,
          products: (id) => `/api/products/${id}/delete`,
          productTypes: (id) => `/api/product-types/${id}/delete`,
          productGroups: (id) => `/api/product-groups/${id}/delete`,
        }
        const pathFor = paths[resource]
        if (!pathFor) throw new Error('This record cannot be deleted here.')
        if (!ids?.length) return

        const failures = []
        for (const id of ids) {
          try {
            await api(pathFor(id), { method: 'POST', body: {} })
          } catch (error) {
            failures.push(error)
          }
        }

        try {
          await refresh()
        } catch (error) {
          if (failures.length === 0) throw error
        }

        if (failures.length === 1) throw failures[0]
        if (failures.length > 1) {
          throw new Error(`${failures.length} of ${ids.length} could not be deleted. ${failures[0].message}`)
        }
      },

      softDelete(collection, id) {
        if (collection !== 'terms') return Promise.reject(new Error('This record cannot be deleted here.'))
        return save(`/api/catalogue-terms/${id}/delete`, 'POST', {})
      },

      restoreTerm(id) {
        return save(`/api/catalogue-terms/${id}/restore`, 'POST', {})
      },

      saveProduct(values) {
        const body = {
          name: values.name,
          code: values.code ?? '',
          categoryId: values.categoryId || null,
          strip: values.strip ?? '',
          pack: values.pack ?? '',
          mrp: values.mrp ?? null,
          ptr: values.ptr ?? null,
          pts: values.pts ?? null,
          scheme: values.scheme ?? '',
        }
        if (values.groupCategoryId) body.groupCategoryId = values.groupCategoryId
        return values.id ? save(`/api/products/${values.id}`, 'PATCH', body) : save('/api/products', 'POST', body)
      },

      // Products > Product: the product list fields only. Old fields (strip,
      // pack, category, tags) are not sent, so stored values stay as they are.
      saveProductListItem(values) {
        const blankToNull = (value) => (value === '' || value == null ? null : value)
        const body = {
          name: values.name,
          sku: values.sku ?? '',
          productTypeId: blankToNull(values.productTypeId),
          packagingUnit: values.packagingUnit ?? '',
          productGroupId: blankToNull(values.productGroupId),
          mrp: blankToNull(values.mrp),
          ptr: blankToNull(values.ptr),
          pts: blankToNull(values.pts),
          scheme: values.scheme ?? '',
          netRate: blankToNull(values.netRate),
          // "2026-11": the month the product is introduced in (the server keeps it once that month has started).
          introducedFrom: blankToNull(values.introducedFrom),
        }
        // Extra category tables: { tableId: itemId or null }.
        if (values.customCategories) body.customCategories = values.customCategories
        return values.id ? save(`/api/products/${values.id}`, 'PATCH', body) : save('/api/products', 'POST', body)
      },

      // Products > Category: kind is 'type' or 'group'.
      saveProductCategory(kind, values) {
        const base = kind === 'type' ? '/api/product-types' : '/api/product-groups'
        const body = { name: values.name }
        return values.id ? save(`${base}/${values.id}`, 'PATCH', body) : save(base, 'POST', body)
      },

      // Extra category tables on the Category page: name and columns
      // ([{ id?, name }], in order; columns left out are removed).
      saveCategoryTable(values) {
        const body = { name: values.name }
        if (values.columns) body.columns = values.columns.map((column) => ({ id: column.id ?? null, name: column.name }))
        return values.id ? save(`/api/product-category-tables/${values.id}`, 'PATCH', body) : save('/api/product-category-tables', 'POST', body)
      },

      // Item of an extra table: values is { columnId: text or null }.
      // Soft delete; the server refuses while a product uses one of its items.
      deleteCategoryTable(id) {
        return save(`/api/product-category-tables/${id}/delete`, 'POST', {})
      },

      saveCategoryItem(tableId, values) {
        const body = values.values ? { values: values.values } : { name: values.name }
        return values.id ? save(`/api/product-category-items/${values.id}`, 'PATCH', body) : save(`/api/product-category-tables/${tableId}/items`, 'POST', body)
      },

      deleteCategoryItem(id) {
        return save(`/api/product-category-items/${id}/delete`, 'POST', {})
      },

      deleteProductCategory(kind, id) {
        return save(`${kind === 'type' ? '/api/product-types' : '/api/product-groups'}/${id}/delete`, 'POST', {})
      },

      deleteProduct(id) {
        return save(`/api/products/${id}/delete`, 'POST', {})
      },

      restoreProduct(id) {
        return save(`/api/products/${id}/restore`, 'POST', {})
      },

      setMasterSheetEntry(year, productId, values) {
        const amount = (value) => (value === '' || value == null ? null : value)
        return save(`/api/master-sheet/${encodeURIComponent(year)}/${productId}`, 'PUT', {
          inclusion: values.inclusion || null,
          stripPack: values.stripPack ?? '',
          mrp: amount(values.mrp),
          ptr: amount(values.ptr),
          pts: amount(values.pts),
          scheme: values.scheme ?? '',
        })
      },

      scanMasterSheet(year) {
        return api(`/api/master-sheet/${encodeURIComponent(year)}/scan`)
      },

      async updateMasterSheetProducts(year) {
        const result = await api(`/api/master-sheet/${encodeURIComponent(year)}/update-products`, { method: 'POST', body: {} })
        await refresh()
        return result
      },

      async addMasterSheetProducts(year, productIds) {
        const result = await api(`/api/master-sheet/${encodeURIComponent(year)}/add-products`, {
          method: 'POST',
          body: { productIds },
        })
        await refresh()
        return result
      },

      createFinancialYear(label) {
        return save('/api/financial-years', 'POST', { label: label.trim() })
      },
    }
  }, [load, refresh])

  const value = useMemo(() => ({ state, actions }), [state, actions])

  return <ErpDataContext.Provider value={value}>{children}</ErpDataContext.Provider>
}
