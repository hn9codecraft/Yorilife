/** First letter of each Latin word. Gujarati and Hindi words are left as written. */
export function titleCase(value) {
  return String(value ?? '').replace(/\p{L}[\p{L}'’-]*/gu, (word) => {
    const first = word.charAt(0)
    if (!/\p{Script=Latin}/u.test(first)) return word
    return first.toUpperCase() + word.slice(1)
  })
}
