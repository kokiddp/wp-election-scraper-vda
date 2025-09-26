(function (window) {
    'use strict';

    if (!window || !window.wp) {
        return;
    }

    var wp = window.wp;
    var data = window.ElectionScraperVdAData || {};
    var blocks = Array.isArray(data.blocks) ? data.blocks : [];

    var registerBlockType = wp.blocks ? wp.blocks.registerBlockType : null;
    var InspectorControls = (wp.blockEditor && wp.blockEditor.InspectorControls) || (wp.editor && wp.editor.InspectorControls);
    var PanelBody = wp.components ? wp.components.PanelBody : null;
    var TextControl = wp.components ? wp.components.TextControl : null;
    var ToggleControl = wp.components ? wp.components.ToggleControl : null;
    var SelectControl = wp.components ? wp.components.SelectControl : null;
    var el = wp.element ? wp.element.createElement : null;
    var Fragment = (wp.element && wp.element.Fragment) || function FragmentFallback(props) {
        return props && props.children ? props.children : null;
    };
    var __ = wp.i18n ? wp.i18n.__ : function (text) {
        return text;
    };

    if (!registerBlockType || !InspectorControls || !PanelBody || !TextControl || !ToggleControl || !SelectControl || !el) {
        return;
    }

    var i18n = data.i18n || {};

    var attributeSchema = {
        title: { type: 'string', default: '' },
        sourceUrl: { type: 'string', default: '' },
        enableCache: { type: 'boolean', default: true },
        layout: { type: 'string', default: 'detailed' }
    };

    blocks.forEach(function (block) {
        if (!block || !block.name) {
            return;
        }

        var schema = block.attributes || attributeSchema;

        registerBlockType(block.name, {
            apiVersion: block.apiVersion || 2,
            title: block.title || block.name,
            description: block.description || '',
            icon: block.icon || 'chart-bar',
            category: block.category || 'widgets',
            keywords: block.keywords || [],
            supports: block.supports || { html: false },
            attributes: schema,
            edit: function (props) {
                var attrs = props.attributes || {};
                var setAttributes = props.setAttributes;
                var className = props.className || '';

                var currentTitle = typeof attrs.title === 'string' ? attrs.title : (schema.title ? schema.title.default : '');
                var currentSourceUrl = typeof attrs.sourceUrl === 'string' ? attrs.sourceUrl : (schema.sourceUrl ? schema.sourceUrl.default : '');
                var currentEnableCache = typeof attrs.enableCache === 'boolean' ? attrs.enableCache : (schema.enableCache ? !!schema.enableCache.default : true);
                var currentLayout = typeof attrs.layout === 'string' ? attrs.layout : (schema.layout ? schema.layout.default : 'detailed');

                var layoutOptions = [
                    { label: i18n.layoutDetailedLabel || __('Dettaglio completo', 'election-scraper-vda'), value: 'detailed' },
                    { label: i18n.layoutChartLabel || __('Grafico (emiciclo)', 'election-scraper-vda'), value: 'chart' }
                ];

                return el(
                    Fragment,
                    {},
                    el(
                        InspectorControls,
                        {},
                        el(
                            PanelBody,
                            { title: i18n.settingsPanelTitle || __('Impostazioni blocco', 'election-scraper-vda'), initialOpen: true },
                            el(TextControl, {
                                label: i18n.titleFieldLabel || __('Titolo (opzionale)', 'election-scraper-vda'),
                                value: currentTitle,
                                onChange: function (value) {
                                    setAttributes({ title: value });
                                },
                                __next40pxDefaultSize: true,
                                __nextHasNoMarginBottom: true
                            }),
                            el(TextControl, {
                                label: i18n.urlFieldLabel || __('URL sorgente', 'election-scraper-vda'),
                                help: i18n.urlFieldHelp || __('Incolla la pagina dei risultati della Regione VdA che vuoi mostrare.', 'election-scraper-vda'),
                                value: currentSourceUrl,
                                onChange: function (value) {
                                    setAttributes({ sourceUrl: value });
                                },
                                __next40pxDefaultSize: true,
                                __nextHasNoMarginBottom: true
                            }),
                            el(SelectControl, {
                                label: i18n.layoutFieldLabel || __('Visualizzazione', 'election-scraper-vda'),
                                value: currentLayout,
                                options: layoutOptions,
                                onChange: function (value) {
                                    setAttributes({ layout: value });
                                },
                                __nextHasNoMarginBottom: true
                            }),
                            el(ToggleControl, {
                                label: i18n.cacheFieldLabel || __('Abilita cache', 'election-scraper-vda'),
                                checked: !!currentEnableCache,
                                onChange: function (value) {
                                    setAttributes({ enableCache: !!value });
                                },
                                __nextHasNoMarginBottom: true
                            })
                        )
                    ),
                    el(
                        'div',
                        { className: className + ' election-scraper-vda-block-editor' },
                        el('strong', {}, block.title || block.name),
                        el('p', {}, i18n.editorPlaceholder || __('I risultati elettorali verranno mostrati nel front-end dopo la configurazione.', 'election-scraper-vda')),
                        currentSourceUrl
                            ? el('p', { className: 'election-scraper-vda-block-editor__url' }, el('code', {}, currentSourceUrl))
                            : el('p', { className: 'election-scraper-vda-block-editor__url--missing' }, i18n.urlFieldHelp || __('Incolla la pagina dei risultati della Regione VdA che vuoi mostrare.', 'election-scraper-vda'))
                    )
                );
            },
            save: function () {
                return null;
            }
        });
    });
})(window);
