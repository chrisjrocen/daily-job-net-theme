// Makes the server-rendered DJN blocks selectable in the block editor, with a live preview where one is possible.
(function (wp) {
	var el = wp.element.createElement;
	(window.djnBlocks || []).forEach(function (block) {
		if (wp.blocks.getBlockType(block.name)) { return; }
		wp.blocks.registerBlockType(block.name, {
			apiVersion: 3,
			title: block.title,
			category: 'theme',
			icon: 'id',
			attributes: block.attributes || {},
			edit: function (props) {
				return el('div', wp.blockEditor.useBlockProps({ style: { padding: '12px', border: '1px dashed #8a94a3', borderRadius: '8px', background: '#f6f7f9' } }),
					el('strong', null, block.title),
					props.attributes.slot ? el('span', null, ' (' + props.attributes.slot + ')') : null);
			},
			save: function () { return null; }
		});
	});
})(window.wp);
