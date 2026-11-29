const { getDefaultConfig } = require('expo/metro-config')
const http = require('http')
const https = require('https')

const config = getDefaultConfig(__dirname)
const API_ORIGIN = process.env.YE_API_ORIGIN || 'http://127.0.0.1:8000'

const previous = config.server?.enhanceMiddleware

config.server = config.server || {}
config.server.enhanceMiddleware = (metroMiddleware, server) => {
  const inner = previous ? previous(metroMiddleware, server) : metroMiddleware
  return (req, res, next) => {
    if (!req.url || !req.url.startsWith('/api')) {
      return inner(req, res, next)
    }
    const target = new URL(API_ORIGIN)
    const lib = target.protocol === 'https:' ? https : http
    const headers = { ...req.headers, host: target.host }
    // The PHP OriginMiddleware blocks browser POSTs from the Expo web origin.
    // This proxy is same-origin for the app; do not forward the browser Origin.
    delete headers.origin
    delete headers.Origin
    delete headers.referer
    delete headers.Referer
    const proxyReq = lib.request(
      {
        protocol: target.protocol,
        hostname: target.hostname,
        port: target.port || (target.protocol === 'https:' ? 443 : 80),
        path: req.url,
        method: req.method,
        headers,
      },
      (proxyRes) => {
        res.writeHead(proxyRes.statusCode, proxyRes.headers)
        proxyRes.pipe(res)
      },
    )
    proxyReq.on('error', () => {
      res.writeHead(502, { 'Content-Type': 'application/json; charset=utf-8' })
      res.end(JSON.stringify({
        success: false,
        error: {
          code: 'api_unreachable',
          message: 'Cannot reach the Yorilife API. Is it running on port 8000?',
        },
      }))
    })
    req.pipe(proxyReq)
  }
}

module.exports = config
