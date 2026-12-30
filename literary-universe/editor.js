(function (wp, labels) {
    const { registerBlockType } = wp.blocks;
    const { useBlockProps } = wp.blockEditor;
    const { TextControl, RangeControl } = wp.components;
    const el = wp.element.createElement;

    for (const kind of ['latest', 'featured', 'archive', 'community', 'fan-club']) {
        registerBlockType('literary-universe/' + kind, {
            title: labels[kind],
            icon: 'book-alt',
            edit({ attributes, setAttributes }) {
                const text = (name, label) => el(TextControl, {
                    label, value: attributes[name] ?? '',
                    onChange: value => setAttributes({ [name]: value }),
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true,
                });
                return el('div', useBlockProps(),
                    el('strong', null, labels[kind]),
                    text('blogId', labels.blog),
                    kind === 'featured' ? text('postId', labels.post) : kind === 'latest' && el(RangeControl, {
                        label: labels.count, value: attributes.count ?? 3, min: 1, max: 25,
                        onChange: count => setAttributes({ count: Number.isInteger(count) ? count : 3 }),
                        __next40pxDefaultSize: true,
                        __nextHasNoMarginBottom: true,
                    }),
                    text('language', labels.language)
                );
            },
            save: () => null,
        });
    }
})(window.wp, window.literaryUniverseLabels);
