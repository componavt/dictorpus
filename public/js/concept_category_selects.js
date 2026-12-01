var conceptCategorySelect2Request = null;

function initConceptCategorySelects(container) {
    var config = $('#concept-category-select-config');

    if (!config.length) {
        return;
    }

    var selector = 'select[name="concept_category_id"], '
        + 'select[name="search_concept_category"], '
        + 'select[data-concept-category]';
    var root = $(container || document);
    var fields = root.find(selector).add(root.filter(selector));

    if (!fields.length) {
        return;
    }

    if (!$('link[href*="select2.min.css"]').length) {
        $('<link>', {
            rel: 'stylesheet',
            href: config.attr('data-css-url')
        }).appendTo('head');
    }

    function initialize() {
        var root_ids = JSON.parse(config.attr('data-root-ids') || '[]');

        fields.each(function () {
            var field = $(this);

            if (!$.contains(document.documentElement, this) || field.data('select2')) {
                return;
            }

            var modal = field.closest('.modal');
            var options = {
                width: '100%',
                allowClear: false,
                templateResult: function (item) {
                    var is_root = item.id !== undefined
                        && $.inArray(String(item.id), root_ids) !== -1;

                    return $('<span>').text(item.text || '')
                        .css('font-weight', is_root ? '700' : '400');
                }
            };

            if (modal.length) {
                options.dropdownParent = modal;
            }

            field.select2(options);
        });
    }

    if ($.fn.select2) {
        initialize();
        return;
    }

    if (!conceptCategorySelect2Request) {
        conceptCategorySelect2Request = $.ajax({
            url: config.attr('data-js-url'),
            dataType: 'script',
            cache: true
        }).fail(function () {
            conceptCategorySelect2Request = null;
        });
    }

    conceptCategorySelect2Request.done(initialize);
}