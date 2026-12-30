;(function (wp, labels) {
  const { createElement: h, useEffect, useState, useRef } = wp.element
  const send = (data) => wp.apiFetch({ path: '/literary-universe/v1/posts', method: 'POST', data })

  function Posts() {
    const requestId = useRef(0)
    const [rows, setRows] = useState([])
    const [more, setMore] = useState(false)
    const [post, setPost] = useState(null)
    const [draft, setDraft] = useState({})
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [when, setWhen] = useState('')
    const [notice, setNotice] = useState('')

    const changed = Object.fromEntries(
      Object.entries(draft).filter(([key, value]) => value !== (post?.[key] ?? '')),
    )
    if (typeof changed.tags === 'string')
      changed.tags = changed.tags
        .split('\n')
        .map((tag) => tag.trim())
        .filter(Boolean)
    const dirty = Object.keys(changed).length > 0
    useEffect(() => {
      if (!dirty) return
      const warn = (event) => {
        event.preventDefault()
        event.returnValue = ''
      }
      window.addEventListener('beforeunload', warn)
      return () => window.removeEventListener('beforeunload', warn)
    }, [dirty])

    function edit(row) {
      setPost(row)
      setDraft({})
      setWhen('')
      setError('')
      setNotice('')
    }
    async function run(body) {
      if (busy) return
      const current = ++requestId.current
      setBusy(true)
      setError('')
      setNotice('')
      try {
        const result = await send(body)
        if (requestId.current !== current) return
        if (result.error) {
          setError(labels[result.error] || labels.REQUEST_FAILED)
        } else if (result.rows) {
          setRows(body.after ? [...rows, ...result.rows] : result.rows)
          setMore(result.rows.length === 10)
          edit(null)
        } else if (result.row) {
          edit(result.row)
          if (body.action !== 'open') setNotice(labels.saved)
        } else setError(labels.REQUEST_FAILED)
      } catch {
        if (requestId.current === current) setError(labels.REQUEST_FAILED)
      } finally {
        if (requestId.current === current) setBusy(false)
      }
    }
    const load = () => run({ action: 'list' })
    useEffect(() => {
      load()
    }, [])

    const button = (text, onClick, disabled = false, primary = false) =>
      h(
        'button',
        {
          type: 'button',
          className: primary ? 'button button-primary' : 'button',
          disabled: busy || disabled,
          onClick,
        },
        text,
      )
    function status(row) {
      const date = row.publishedAt && new Date(row.publishedAt)
      const state = !date ? labels.draft : date > new Date() ? labels.scheduled : labels.live
      return (
        state +
        (date ? ' · ' + date.toLocaleString() : '') +
        (row.gated ? ' · ' + labels.gated : '')
      )
    }
    function field(key, lines, maxLength) {
      return h(
        'label',
        null,
        labels[key],
        h(lines ? 'textarea' : 'input', {
          style: {
            display: 'block',
            width: '100%',
            font: key === 'markdown' ? '1em monospace' : 'inherit',
          },
          rows: lines,
          maxLength,
          disabled: busy,
          value: draft[key] ?? post[key] ?? '',
          onChange: (e) => setDraft({ ...draft, [key]: e.target.value }),
        }),
      )
    }
    const stack = { display: 'grid', gap: '1rem', maxWidth: '48rem' }
    const actions = { display: 'flex', flexWrap: 'wrap', gap: '0.75rem', alignItems: 'center' }
    const list = () =>
      h(
        'div',
        { style: stack },
        h(
          'div',
          { style: actions },
          button(labels.newPost, () => edit({ version: null, isAIGenerated: false }), false, true),
          button(labels.refresh, load),
        ),
        !rows.length && !busy && !error && h('p', null, labels.empty),
        rows.map((row) =>
          h(
            'div',
            { key: row.id, style: actions },
            button(row.title || row.id, () => run({ action: 'open', id: row.id })),
            h('small', null, status(row)),
          ),
        ),
        more && button(labels.more, () => run({ action: 'list', after: rows[rows.length - 1].id })),
      )
    function editor() {
      const { id, version } = post
      const canSave =
        dirty && (draft.title ?? post.title ?? '').trim() && (draft.slug ?? post.slug ?? '').trim()
      const scheduled = post.publishedAt && new Date(post.publishedAt) > new Date()
      const publish = () => {
        if (when && !(Date.parse(when) > Date.now())) return setError(labels.future)
        if (window.confirm(when ? labels.confirmSchedule : labels.confirmPublish)) {
          run({
            action: 'publish',
            id,
            version,
            ...(when && { publishAt: new Date(when).toISOString() }),
          })
        }
      }
      return h(
        'div',
        { style: stack },
        h(
          'div',
          { style: actions },
          button(labels.back, () => {
            if (!dirty || window.confirm(labels.discard)) load()
          }),
          h('strong', null, status(post)),
          id && h('code', null, id),
        ),
        !post.gated && !post.publishedAt && h('small', null, labels.publicPost),
        field('title', undefined, 200),
        field('slug', undefined, 100),
        field('intro', 3, 500),
        post.markdown === null ? h('p', null, labels.rich) : field('markdown', 16),
        field('tags', 2),
        h(
          'label',
          null,
          h('input', {
            type: 'checkbox',
            disabled: busy,
            checked: draft.isAIGenerated ?? post.isAIGenerated ?? false,
            onChange: (event) => setDraft({ ...draft, isAIGenerated: event.target.checked }),
          }),
          ' ',
          labels.generated,
        ),
        h(
          'div',
          { style: actions },
          button(
            id ? labels.save : labels.create,
            () => run({ action: 'save', id, version, post: changed }),
            !canSave,
            true,
          ),
          id && h('small', null, labels.saveFirst),
        ),
        id &&
          (!post.publishedAt || scheduled) &&
          h(
            'div',
            { style: actions },
            h(
              'label',
              null,
              labels.when,
              ' ',
              h('input', {
                type: 'datetime-local',
                value: when,
                disabled: busy,
                onChange: (e) => setWhen(e.target.value),
              }),
            ),
            button(when ? labels.schedule : labels.publish, publish, dirty),
          ),
        id &&
          post.publishedAt &&
          button(
            labels.unpublish,
            () => {
              if (window.confirm(labels.confirmUnpublish)) run({ action: 'unpublish', id, version })
            },
            dirty,
          ),
      )
    }
    return h(
      'section',
      { style: stack, 'aria-busy': busy },
      h('h1', null, labels.heading),
      error && h('p', { role: 'alert' }, error),
      h('div', { role: 'status' }, busy ? labels.working : notice),
      post ? editor() : list(),
    )
  }

  wp.element.createRoot(document.getElementById('lu-posts')).render(h(Posts))
})(window.wp, window.luAuthorLabels)
