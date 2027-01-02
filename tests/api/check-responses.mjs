// Compares every /api/v1 response of a Newman run with docs/api/openapi.json (P7-06.9), so the document the
// frontend generates its client from cannot drift from what the server sends. Run by scripts/ci/api-test.sh.
//
//   node tests/api/check-responses.mjs <openapi.json> <directory with Newman JSON exports>
import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import Ajv2020 from 'ajv/dist/2020.js'

const [, , specFile, directory] = process.argv
const spec = JSON.parse(readFileSync(specFile, 'utf8'))

/** A field the document does not name is an error, unless the schema is a free-form map. */
function strict(node, insideAllOf = false) {
  if (Array.isArray(node)) return node.map((item) => strict(item, insideAllOf))
  if (node === null || typeof node !== 'object') return node
  const copy = Object.fromEntries(Object.entries(node).map(([key, value]) => [key, strict(value, key === 'allOf')]))
  if ([copy.type].flat().includes('object') && copy.properties && !('additionalProperties' in copy) && !insideAllOf) {
    copy.additionalProperties = false
  }
  return copy
}

const ajv = new Ajv2020({ strict: false, validateFormats: false, allErrors: true })
ajv.addSchema({ $id: 'api', components: strict(spec.components) })
const withRefs = (schema) => JSON.parse(JSON.stringify(strict(schema)).replaceAll('"#/components/', '"api#/components/'))

// Literal segments win over parameters: /customers/options before /customers/{customer}.
const routes = Object.keys(spec.paths)
  .filter((path) => path.startsWith('/api/v1/'))
  .sort((a, b) => a.split('{').length - b.split('{').length)
  .map((path) => [path, new RegExp(`^${path.replace(/\{\w+\}/g, '[^/]+')}$`)])

const validators = new Map()
function problemsOf(method, path, response) {
  const operation = spec.paths[path][method]
  const key = `${method} ${path} ${response.code}`
  let documented = operation?.responses[response.code]
  if (!documented) return ['status is not documented']
  if (documented.$ref) documented = spec.components.responses[documented.$ref.split('/').pop()]

  const type = (response.header ?? []).find((h) => h.key.toLowerCase() === 'content-type')?.value.split(';')[0]
  const body = Buffer.from(response.stream?.data ?? [])
  if (!documented.content) return body.length ? ['has a body, but none is documented'] : []
  const media = documented.content[type]
  if (!media) return [`content type ${type} is not documented`]
  if (type !== 'application/json') return []

  if (!validators.has(key)) validators.set(key, ajv.compile(withRefs(media.schema)))
  const validate = validators.get(key)
  if (validate(JSON.parse(body.toString()))) return []
  return validate.errors.map(({ instancePath, message, params }) =>
    `${instancePath.replace(/\/\d+(?=\/|$)/g, '/*') || '/'} ${message} ${params.additionalProperty ?? params.allowedValues ?? ''}`.trim())
}

const found = new Map()
const operations = new Set()
let checked = 0
for (const file of readdirSync(directory).filter((name) => name.endsWith('.json'))) {
  for (const { request, response } of JSON.parse(readFileSync(join(directory, file), 'utf8')).run.executions) {
    const url = `/${(request.url.path ?? []).join('/')}`
    if (!url.startsWith('/api/v1/') || !response) continue
    const method = request.method.toLowerCase()
    const path = routes.find(([path, pattern]) => pattern.test(url) && spec.paths[path][method])?.[0]
    checked++
    if (path) operations.add(`${method} ${path}`)
    for (const problem of path ? problemsOf(method, path, response) : ['endpoint is not documented']) {
      const line = `${request.method} ${path ?? url} ${response.code}: ${problem}`
      found.set(line, (found.get(line) ?? 0) + 1)
    }
  }
}

for (const [line, count] of found) console.log(`GAGAL  ${line} (${count}x)`)
console.log(`${checked} respons /api/v1 dari ${operations.size} operasi dibandingkan dengan OpenAPI, ${found.size} perbedaan.`)
process.exit(found.size > 0 || checked === 0 ? 1 : 0)
