/** Profile photo rules shared by the picker and the API (JPEG or PNG, 5 MB). */

export const PHOTO_MAX_BYTES = 5 * 1024 * 1024

/** Compress at pick time so typical phone photos stay under 5 MB. No system crop. */
export const PHOTO_PICKER_OPTIONS = {
  mediaTypes: ['images'],
  quality: 0.7,
  allowsEditing: false,
}

const TYPES = new Set(['image/jpeg', 'image/jpg', 'image/png'])

export function photoRejection(asset) {
  if (!asset) return 'type'
  const mime = String(asset.mimeType || asset.type || '').toLowerCase()
  const name = String(asset.fileName || asset.name || asset.uri || '').toLowerCase()
  const typeOk = TYPES.has(mime) || (!mime && /\.(jpe?g|png)(\?|$)/.test(name))
  if (!typeOk) return 'type'
  const size = typeof asset.fileSize === 'number'
    ? asset.fileSize
    : (typeof asset.size === 'number' ? asset.size : null)
  if (size !== null && size > PHOTO_MAX_BYTES) return 'size'
  return null
}

export function photoFileFromAsset(asset) {
  return {
    uri: asset.uri,
    name: asset.fileName || 'photo.jpg',
    mimeType: asset.mimeType || 'image/jpeg',
  }
}
