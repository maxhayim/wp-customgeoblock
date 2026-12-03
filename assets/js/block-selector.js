/* Editor script for the CustomGeoBlock selector block. Plain ES5, no build step. */
(function (wp) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var c = wp.components;
	wp.blocks.registerBlockType('customgeoblock/selector', {
		edit: function (props) {
			var a = props.attributes;
			function set(key) { return function (v) { var o = {}; o[key] = v; props.setAttributes(o); }; }
			return el('div', useBlockProps(),
				el(InspectorControls, {},
					el(c.PanelBody, { title: __('Selector', 'customgeoblock') },
						el(c.SelectControl, { label: __('Type', 'customgeoblock'), value: a.type, onChange: set('type'), options: [
							{ label: __('Language', 'customgeoblock'), value: 'language' },
							{ label: __('Region', 'customgeoblock'), value: 'region' },
							{ label: __('Both', 'customgeoblock'), value: 'both' }
						] }),
						el(c.TextControl, { label: __('Languages (e.g. en, zh-CN, es)', 'customgeoblock'), value: a.languages, onChange: set('languages') }),
						el(c.TextControl, { label: __('Regions (country codes, e.g. US, CN)', 'customgeoblock'), value: a.regions, onChange: set('regions') }),
						el(c.SelectControl, { label: __('Style', 'customgeoblock'), value: a.style, onChange: set('style'), options: [
							{ label: __('Links', 'customgeoblock'), value: 'list' },
							{ label: __('Dropdown', 'customgeoblock'), value: 'dropdown' }
						] }),
						el(c.ToggleControl, { label: __('Show "Original website"', 'customgeoblock'), checked: a.show_original === '1', onChange: function (v) { props.setAttributes({ show_original: v ? '1' : '0' }); } })
					)
				),
				el(wp.serverSideRender, { block: 'customgeoblock/selector', attributes: a })
			);
		},
		save: function () { return null; }
	});
})(window.wp);
