/** Comments shown on a product card. The products payload wins, even when the entry id and status are unchanged. */
export function cardComments(product, fetched = []) {
  if (Array.isArray(product?.comments)) return product.comments
  return Array.isArray(fetched) ? fetched : []
}
