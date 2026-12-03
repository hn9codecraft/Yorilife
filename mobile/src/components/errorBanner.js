/**
 * The banner is a row. A column with flex:1 on the text gives that text no
 * height, so a wrong password painted an empty red box.
 */
export function errorBannerModel(message) {
  const text = typeof message === 'string' ? message : ''
  if (!text) return null
  return {
    message: text,
    containerStyle: {
      flexDirection: 'row',
      alignItems: 'flex-start',
    },
    textStyle: {
      flexGrow: 1,
      flexShrink: 1,
    },
  }
}
