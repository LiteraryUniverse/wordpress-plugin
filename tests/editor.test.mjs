import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { runInNewContext } from 'node:vm'

const blocks = new Map()
const wp = {
    blocks: { registerBlockType: (name, settings) => blocks.set(name, settings) },
    blockEditor: { useBlockProps: () => ({}) },
    components: { TextControl: 'text', RangeControl: 'range' },
    element: { createElement: (type, props, ...children) => ({ type, props, children }) },
}
const labels = { latest: 'Latest', featured: 'Featured', blog: 'Blog', post: 'Post', count: 'Count', language: 'Language' }
const script = readFileSync(new URL('../literary-universe/editor.js', import.meta.url), 'utf8')
runInNewContext(script, { window: { wp, literaryUniverseLabels: labels } })

for (const kind of ['latest', 'featured']) {
    test(kind + ' edits only its own settings and saves no cached HTML', () => {
        const block = blocks.get('literary-universe/' + kind)
        const attributes = {}
        const { children } = block.edit({
            attributes,
            setAttributes: patch => Object.assign(attributes, patch),
        })
        const [, blog, selection, language] = children
        assert.equal(blog.props.value, '')
        blog.props.onChange('ink')
        language.props.onChange('cs')
        if (kind === 'latest') {
            assert.equal(selection.type, 'range')
            assert.equal(selection.props.max, 25)
            assert.equal(selection.props.value, 3)
            selection.props.onChange(undefined)
            assert.equal(attributes.count, 3)
            selection.props.onChange(5)
            assert.deepEqual(attributes, { blogId: 'ink', language: 'cs', count: 5 })
        } else {
            assert.equal(selection.type, 'text')
            selection.props.onChange('abc')
            assert.deepEqual(attributes, { blogId: 'ink', language: 'cs', postId: 'abc' })
        }
        assert.equal(block.save(), null)
    })
}

for (const kind of ['community', 'archive', 'fan-club']) {
    test(kind + ' uses only a blog and optional language', () => {
        const block = blocks.get('literary-universe/' + kind)
        const { children } = block.edit({ attributes: {}, setAttributes() {} })
        assert.deepEqual(children.filter(x => x?.type === 'text').map(x => x.props.label), ['Blog', 'Language'])
        assert.equal(block.save(), null)
    })
}

test('Czech catalogue covers all editor and public strings', () => {
    const read = path => readFileSync(new URL('../literary-universe/' + path, import.meta.url), 'utf8')
    const catalogue = read('languages/literary-universe-cs_CZ.po')
    for (const file of ['author.php', 'literary-universe.php']) {
        for (const [, label] of read(file).matchAll(/__\( '([^']+)', 'literary-universe' \)/g)) {
            assert.ok(catalogue.includes('msgid "' + label + '"'), label)
        }
    }
})
