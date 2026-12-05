export class ApiError extends Error {
  constructor({ code, message, details, status } = {}) {
    const text = typeof message === 'string' && message !== '' ? message : 'Something went wrong.'
    super(text)
    this.name = 'ApiError'
    this.message = text
    this.code = code || 'unknown'
    this.details = details || {}
    this.status = status || 0
  }
}
