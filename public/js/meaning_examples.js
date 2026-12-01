/**
 * Подтверждает выбранное значение употребления.
 */
function checkExampleMeaning(el) {
    saveExampleAnnotation(el, 'meaning', {
        meaning_id: $(el).attr('data-meaning-id')
    });
}

/**
 * Подтверждает выбранную привязку грамсета.
 */
function checkExampleGramset(el) {
    saveExampleAnnotation(el, 'gramset', {
        gramset_id: $(el).attr('data-gramset-id'),
        wordform_id: $(el).attr('data-wordform-id')
    });
}

/**
 * Сохраняет разметку и заменяет блок его актуальной серверной версией.
 */
function saveExampleAnnotation(el, action, data) {
    var word = $(el).closest('w');
    var page = word.closest('.meaning-example-search');
    var block = word.children('.links-to-lemmas');

    if (!block.length || block.data('saving')) {
        return;
    }

    block.data('saving', true);
    block.find('.example-review-plus, .example-review-reset')
        .prop('disabled', true);

    data._token = page.attr('data-csrf-token');
    data.distance_from = page.attr('data-distance-from');
    data.distance_to = page.attr('data-distance-to');
    data.whole_sentence = page.attr('data-whole-sentence') || 0;
    data.source_w_id = word.attr('data-source-w-id');
    data.original = word.attr('data-original') || 0;
    data.fragment_id = String(data.original) === '1' ? 0 : word.attr('data-fragment-id');
    data.synset_id = page.attr('data-synset-id') || '';
    data.examples_return = page.attr('data-examples-return') || '';

    var word_key = word.attr('data-word-key') || word.attr('id');

    $.ajax({
        url: page.attr('data-word-block-url') + '/' + word_key + '/' + action,
        type: 'POST',
        data: data,
        success: function (html) {
            block.html(html).data('downloaded', 1);
            page.find('w[data-word-key]').filter(function () {
                return $(this).attr('data-word-key') === word_key;
            }).children('.links-to-lemmas').not(block)
                .hide()
                .data('downloaded', 0);

            page.find('.example-original-content')
                .data('downloaded', 0);
            applyExampleSourceState(word, block);
            updateExampleCollocationMarks();
            refreshExampleSentenceActions(word.closest('.example-card'), block);
        },
        error: function () {
            alert(page.attr('data-save-error'));
        },
        complete: function () {
            block.data('saving', false);
            block.find('.example-review-plus, .example-review-reset')
                .prop('disabled', false);
            finishExcludedExample(word.closest('.example-card'));
        }
    });

}

/**
 * Сбрасывает выбор значения и грамсета для употребления.
 */
function resetExampleAnnotation(el) {
    saveExampleAnnotation(el, 'reset', {});
}

/**
 * Загружает соседние значения при открытии списка и фильтрует их по лемме.
 */
function initExamplePartnerSelect() {
    var partner_select = $('#example-search-partner');

    if (!partner_select.length) {
        return;
    }

    var form = partner_select.closest('form');

    partner_select.select2({
        width: '100%',
        allowClear: true,
        minimumInputLength: 0,
        maximumInputLength: 100,
        placeholder: partner_select.attr('data-placeholder'),
        ajax: {
            url: partner_select.attr('data-search-url'),
            dataType: 'json',
            delay: 250,
            cache: false,
            data: function (params) {
                return {
                    q: params.term || '',
                    page: params.page || 1,
                    partner_category_id: form.find('[name="partner_category_id"]').val() || '',
                    partner_gramset_ids: form.find('[name="partner_gramset_ids[]"]').val() || [],
                    partner_pos_id: form.find('[name="partner_pos_id"]').val() || 0,
                    source_gramset_ids: form.find('[name="source_gramset_ids[]"]').val() || [],
                    corpus_ids: form.find('[name="corpus_ids[]"]').val() || [],
                    distance_from: form.find('[name="distance_from"]').val(),
                    distance_to: form.find('[name="distance_to"]').val(),
                    only_checked: form.find('input[type="checkbox"][name="only_checked"]').prop('checked') ? 1 : 0,
                    same_gramset: form.find('input[type="checkbox"][name="same_gramset"]').prop('checked') ? 1 : 0,
                    source_only_checked: form.find('input[type="checkbox"][name="source_only_checked"]').prop('checked') ? 1 : 0,
                    whole_sentence: form.find('input[type="checkbox"][name="whole_sentence"]').prop('checked') ? 1 : 0
                };
            },
            processResults: function (data) {
                return data;
            }
        }
    });

    var topic = form.find('[name="partner_category_id"]');
    var topic_check = 0;

    topic.off('change.examplePartnerTopic').on('change.examplePartnerTopic', function () {
        var check = ++topic_check;
        var category_id = topic.val() || '';
        var meaning_id = partner_select.val();

        partner_select.select2('close');

        if (!category_id || !meaning_id) {
            return;
        }

        $.getJSON(partner_select.attr('data-search-url'), {
            partner_category_id: category_id,
            check_partner_meaning_id: meaning_id
        }).done(function (result) {
            if (check === topic_check && partner_select.val() === meaning_id
                && result && result.matches_topic === false) {
                partner_select.val(null).trigger('change');
            }
        });
    });

    form.find('[name="partner_pos_id"]')
        .off('change.examplePartnerPos')
        .on('change.examplePartnerPos', function () {
            partner_select.select2('close');

            var filter_pos_id = parseInt($(this).val(), 10) || 0;

            if (!filter_pos_id || !partner_select.val()) {
                return;
            }

            var selected = partner_select.select2('data')[0] || {};
            var partner_pos_id = parseInt(selected.pos_id || partner_select.find('option:selected').attr('data-pos-id'), 10) || 0;

            if (partner_pos_id > 0 && partner_pos_id !== filter_pos_id) {
                partner_select.val(null).trigger('change');
            }
        });

    form.on(
        'change',
        '[name="source_gramset_ids[]"], [name="corpus_ids[]"], '
        + '[name="distance_from"], [name="distance_to"], '
        + 'input[type="checkbox"][name="only_checked"], '
        + 'input[type="checkbox"][name="same_gramset"], '
        + 'input[type="checkbox"][name="source_only_checked"], '
        + 'input[type="checkbox"][name="whole_sentence"]',
        function () {
            partner_select.select2('close');
        }
    );

    initExamplePartnerGramsets(partner_select);
}

/**
 * Сбрасывает кэш разборов при возврате фокуса и обновляет страницу после bfcache.
 */
function initExampleCollocationLinks() {
    $(window)
        .off('focus.exampleCollocations')
        .on('focus.exampleCollocations', function () {
            $('.meaning-example-sentence .links-to-lemmas')
                .data('downloaded', 0);

            $('.example-original-content')
                .data('downloaded', 0);

            refreshExampleRecordedPartners();
        });

    $(window)
        .off('pageshow.exampleCollocations')
        .on('pageshow.exampleCollocations', function (event) {
            var page_event = event.originalEvent || event;

            if (page_event.persisted) {
                window.location.reload();
            }
        });
}

/**
 * Сохраняет оценку исходного значения из панели карточки.
 */
function rateSourceExample(el) {
    var card = $(el).closest('.example-card');
    var page = card.closest('.meaning-example-search');

    if (card.data('rating-saving')) {
        return;
    }

    card.data('rating-saving', true);
    card.find('.example-rating-button').prop('disabled', true);

    $.ajax({
        url: page.attr('data-word-block-url')
            + '/' + card.attr('data-source-word-key')
            + '/relevance',
        type: 'POST',
        dataType: 'json',
        data: {
            _token: page.attr('data-csrf-token'),
            relevance: $(el).attr('data-relevance'),
            source_w_id: card.attr('data-source-w-id'),
            fragment_id: card.attr('data-fragment-id'),
            distance_from: page.attr('data-distance-from'),
            distance_to: page.attr('data-distance-to'),
            synset_id: page.attr('data-synset-id') || '',
            whole_sentence: page.attr('data-whole-sentence') || 0,
        },
        success: function (result) {
            var relevance = parseInt(result.relevance, 10);

            updateExampleRating(card, relevance);

            page.find('.links-to-lemmas').hide().data('downloaded', 0);
            page.find('.example-original-content').data('downloaded', 0);

            if (relevance > 0) {
                refreshExampleSentenceActions(card);
            }
        },
        error: function () {
            alert(page.attr('data-save-error'));
        },
        complete: function () {
            card.data('rating-saving', false);
            card.find('.example-rating-button').prop('disabled', false);
        }
    });
}

/**
 * Обновляет звезду и доступность кнопок либо убирает исключённую карточку.
 */
function updateExampleRating(card, relevance, keep_card) {
    if (isNaN(relevance) || relevance < 0 || relevance > 10) {
        return;
    }

    if (relevance === 0 && !keep_card) {
        window.location.reload();
        return;
    }

    var star = card.find('.example-source-rating');

    star.empty();

    if (relevance > 1) {
        $('<span>')
            .addClass('glyphicon glyphicon-star relevance-' + relevance)
            .appendTo(star);
    }

    card.find('.example-rating-button').each(function () {
        var button_relevance = parseInt(
            $(this).attr('data-relevance'),
            10
        );

        $(this).toggle(button_relevance !== relevance);
    });
}

/**
 * Убирает карточку и пустую группу предложения.
 */
function removeExampleCard(card) {
    var group = card.closest('.example-sentence-group');
    var page = card.closest('.meaning-example-search');

    card.remove();

    if (group.length && !group.find('.example-card').length) {
        group.remove();

        var counter = page.find('.example-result-total');
        var total = parseInt(counter.text(), 10);

        if (!isNaN(total)) {
            counter.text(Math.max(0, total - 1));
        }
    }
}

/**
 * Раскрывает оригинал и загружает его вместе с готовыми разборами.
 */
/**
 * Раскрывает оригинал и загружает его вместе с готовыми разборами.
 */
function toggleExampleOriginal(el) {
    var button = $(el);
    var panel = button.closest('.example-original-panel');
    var content = panel.children('.example-original-content');
    var page = button.closest('.meaning-example-search');
    var expanded = button.attr('aria-expanded') === 'true';

    if (expanded) {
        setExampleOriginalExpanded(button, content, false);
        return;
    }

    if (content.data('downloaded')) {
        setExampleOriginalExpanded(button, content, true);
        return;
    }

    if (content.data('loading')) {
        return;
    }

    content.data('loading', true);
    button.prop('disabled', true);

    $.ajax({
        url: button.attr('data-url'),
        type: 'GET',
        data: {
            distance_from: page.attr('data-distance-from'),
            distance_to: page.attr('data-distance-to'),
            examples_return: page.attr('data-examples-return') || '',
            synset_id: page.attr('data-synset-id') || '',
            whole_sentence: page.attr('data-whole-sentence') || 0,
        },
        success: function (html) {
            content.html(html).data('downloaded', 1);

            updateExampleCollocationMarks();

            setExampleOriginalExpanded(
                button,
                content,
                true
            );
        },
        error: function () {
            button.removeData('restore-scroll');
            alert(page.attr('data-save-error'));
        },
        complete: function () {
            content.data('loading', false);
            button.prop('disabled', false);
        }
    });
}

/**
 * Отмечает слова, чьи подтверждённые значения записаны как партнёры источника.
 */
function updateExampleCollocationMarks() {
    $('.meaning-example-search w.word-linked').each(function () {
        var word = $(this);
        var review = word.children('.links-to-lemmas')
            .children('.example-review-block')
            .first();

        if (!review.length) {
            return;
        }

        var recorded = review.attr('data-collocation-recorded') === '1';
        var mark = word.children('.example-recorded-partner');

        word.toggleClass('example-collocation-recorded', recorded);

        if (!recorded) {
            mark.remove();
            return;
        }

        if (!mark.length) {
            var page = word.closest('.meaning-example-search');
            var label = page.attr('data-collocation-recorded-label');

            $('<span>')
                .addClass('example-recorded-partner')
                .attr('title', label)
                .attr('aria-label', label)
                .append($('<i>').addClass('fas fa-book-open').attr('aria-hidden', 'true'))
                .appendTo(word);
        }
    });
}

/**
 * Меняет видимость оригинала и сохраняет состояние карточки в адресе.
 */
function setExampleOriginalExpanded(button, content, expanded) {
    var card = button.closest('.example-card');
    var card_id = card.attr('id');

    content.toggle(expanded);

    button.attr('aria-expanded', expanded ? 'true' : 'false')
        .text(button.attr(expanded ? 'data-hide' : 'data-show'));

    if (card_id) {
        var url = new URL(window.location.href);

        if (expanded) {
            url.searchParams.set('open_original', '1');
            url.hash = card_id;
        } else if (url.hash === '#' + card_id) {
            url.searchParams.delete('open_original');
        }

        window.history.replaceState(window.history.state, '', url.href);
    }

    if (expanded && button.data('restore-scroll')) {
        button.removeData('restore-scroll');

        if (card.length) {
            card[0].scrollIntoView({ block: 'start' });
        }
    }
}

/**
 * Восстанавливает оригинал карточки, указанной в адресе возврата.
 */
function restoreExampleOriginal() {
    var url = new URL(window.location.href);

    if (url.searchParams.get('open_original') !== '1') {
        return;
    }

    var card_id = url.hash.substring(1);

    if (!card_id) {
        return;
    }

    var card_element = document.getElementById(card_id);

    if (!card_element) {
        return;
    }

    var card = $(card_element);

    if (!card.hasClass('example-card') || !card.closest('.meaning-example-search').length) {
        return;
    }

    var button = card.find('.example-original-toggle').first();

    if (!button.length || button.attr('aria-expanded') === 'true') {
        return;
    }

    button.data('restore-scroll', true);
    toggleExampleOriginal(button[0]);
}

/**
 * Обновляет признаки сочетаемости и ссылки в уже загруженных разборах.
 */
function applyExampleRecordedPartners(page, partners) {
    page.find('.example-review-block').each(function () {
        var review = $(this);
        var block = review.closest('.links-to-lemmas');

        if (block.data('saving')) {
            return;
        }

        var meaning_id = review.attr('data-checked-meaning-id') || '0';

        var collocation_id = Object.prototype.hasOwnProperty.call(
            partners,
            meaning_id
        ) ? parseInt(partners[meaning_id], 10) : 0;

        var recorded = collocation_id > 0;

        review.attr(
            'data-collocation-recorded',
            recorded ? '1' : '0'
        );

        var link = review.find('.example-collocation-actions a').first();

        if (!link.length || meaning_id === '0') {
            return;
        }

        var url = new URL(link.attr('href'), window.location.href);

        if (recorded) {
            url.searchParams.delete('partner_id');
            url.searchParams.set('edit', String(collocation_id));
            url.hash = 'collocation-' + collocation_id;

            link.text(page.attr('data-delete-collocation-label'))
                .attr('title', page.attr('data-delete-collocation-hint'));
        } else {
            url.searchParams.delete('edit');
            url.searchParams.set('partner_id', meaning_id);
            url.hash = '';

            link.text(page.attr('data-add-collocation-label'))
                .removeAttr('title');
        }

        link.attr('href', url.href);
    });

    updateExampleCollocationMarks();
}

/**
 * Одним запросом получает актуальную сочетаемость исходного значения.
 */
function refreshExampleRecordedPartners() {
    var page = $('.meaning-example-search').first();
    var url = page.attr('data-recorded-partners-url');

    if (!page.length || !url || page.data('collocations-refreshing')) {
        return;
    }

    page.data('collocations-refreshing', true);

    $.ajax({
        url: url,
        type: 'GET',
        dataType: 'json',
        cache: false,
        success: function (result) {
            if (
                !result
                || !result.partners
                || typeof result.partners !== 'object'
            ) {
                return;
            }

            applyExampleRecordedPartners(page, result.partners);
        },
        error: function (xhr) {
            console.warn(
                'Could not refresh example collocations:',
                xhr.status
            );
        },
        complete: function () {
            page.data('collocations-refreshing', false);
        }
    });
}

/**
 * Удаляет сочетаемость без перехода в редактор.
 */
function deleteExampleCollocation(el, event) {
    var link = $(el);
    var url = new URL(link.attr('href'), window.location.href);
    var collocation_id = url.searchParams.get('edit');

    if (!collocation_id || !/^[1-9][0-9]*$/.test(collocation_id)) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    var page = link.closest('.meaning-example-search');

    if (page.data('collocation-deleting')) {
        return;
    }

    if (!window.confirm(page.attr('data-delete-collocation-confirm'))) {
        return;
    }

    page.data('collocation-deleting', true);

    var data = {
        _token: page.attr('data-csrf-token')
    };

    var synset_id = page.attr('data-synset-id');

    if (synset_id) {
        data.synset_id = synset_id;
    }

    $.ajax({
        url: url.origin + url.pathname.replace(/\/$/, '') + '/' + collocation_id,
        type: 'DELETE',
        dataType: 'json',
        data: data
    }).done(function (result) {
        applyExampleRecordedPartners(page, result.partners);

        page.find('.collocation-example-action').filter(function () {
            return $(this).attr('data-collocation-id') === collocation_id;
        }).remove();

        page.find('.links-to-lemmas')
            .hide()
            .data('downloaded', 0);

        page.find('.example-original-content')
            .data('downloaded', 0);
    }).fail(function () {
        alert(page.attr('data-delete-collocation-error'));
    }).always(function () {
        page.data('collocation-deleting', false);
    });

}

/**
 * Сбрасывает соседние разборы и обновляет действия карточек предложения.
 */
function refreshExampleSentenceActions(card, current_block) {
    var group = card.closest('.example-sentence-group');
    var cards = group.length ? group.find('.example-card') : card;

    var blocks = cards.find('.links-to-lemmas');

    if (current_block && current_block.length) {
        blocks = blocks.not(current_block);
    }

    blocks.hide().data('downloaded', 0);

    cards.each(function () {
        refreshExampleAttachmentActions($(this));
    });
}

/**
 * Получает серверный HTML действий для конкретного исходного употребления.
 */
function refreshExampleAttachmentActions(card) {
    var page = card.closest('.meaning-example-search');
    var container = card.children('.example-attachment-actions');
    var error = card.children('.example-attachment-refresh-error');
    var base_url = page.attr('data-attachment-actions-url');

    if (!base_url || !container.length) {
        return;
    }

    var version = (card.data('attachment-actions-version') || 0) + 1;
    var params = new URL(window.location.href).searchParams;
    var same_gramset = params.get('same_gramset');
    var partner_gramset_ids = [];

    params.forEach(function (value, name) {
        if (/^partner_gramset_ids\[\d*\]$/.test(name)) {
            partner_gramset_ids.push(value);
        }
    });

    card.data('attachment-actions-version', version);

    container.find('button[type="submit"]').prop('disabled', true);
    error.text('');

    $.ajax({
        url: base_url + '/' + card.attr('data-source-word-key'),
        type: 'GET',
        dataType: 'html',
        cache: false,
        data: {
            source_w_id: card.attr('data-source-w-id'),
            fragment_id: card.attr('data-fragment-id') || 0,
            original: 0,
            distance_from: page.attr('data-distance-from'),
            distance_to: page.attr('data-distance-to'),
            whole_sentence: page.attr('data-whole-sentence') || 0,
            same_gramset: same_gramset === null ? 1 : same_gramset,
            partner_meaning_id: params.get('partner_meaning_id') || '',
            partner_pos_id: params.get('partner_pos_id') || 0,
            partner_gramset_ids: partner_gramset_ids,
            synset_id: page.attr('data-synset-id') || ''
        }
    }).done(function (html) {
        if (card.data('attachment-actions-version') !== version) {
            return;
        }

        container.html(html);
        error.text('');
    }).fail(function () {
        if (card.data('attachment-actions-version') !== version) {
            return;
        }

        error.text(page.attr('data-refresh-actions-error'));
    });
}

/**
 * Применяет серверную оценку и состояние исходного употребления.
 */
function applyExampleSourceState(word, block) {
    var card = word.closest('.example-card');
    var review = block.find('.example-review-block').first();
    var relevance = parseInt(review.attr('data-source-relevance'), 10);
    var excluded = review.attr('data-source-excluded') === '1';

    if (!isNaN(relevance)) {
        updateExampleRating(card, relevance, excluded);
    }

    if (review.attr('data-is-source-word') === '1') {
        markExampleSourceExcluded(card, block, excluded);
    }
}

/**
 * Оставляет исключённую карточку до закрытия разбора.
 * При сбросе выбора отменяет отложенное скрытие.
 */
function markExampleSourceExcluded(card, block, excluded) {
    var previous = card.data('source-exclusion-observer');

    if (previous) {
        previous.disconnect();
    }

    card.removeData('source-exclusion-observer');
    card.removeData('source-exclusion-block');
    card.data('source-excluded', excluded);

    var notice = card.children('.example-source-excluded-notice');

    if (!excluded) {
        notice.remove();
        return;
    }

    if (!notice.length) {
        notice = $('<div>')
            .addClass('example-source-excluded-notice alert alert-info')
            .attr('role', 'status')
            .prependTo(card);
    }

    notice.text(
        card.closest('.meaning-example-search')
            .attr('data-source-excluded-message')
    );

    card.data('source-exclusion-block', block);

    var observer = new MutationObserver(function () {
        finishExcludedExample(card);
    });

    observer.observe(block[0], {
        attributes: true,
        attributeFilter: ['style', 'class']
    });

    card.data('source-exclusion-observer', observer);

    finishExcludedExample(card);
}

/**
 * Убирает карточку после закрытия разбора и завершения сохранения.
 */
function finishExcludedExample(card) {
    if (!card.data('source-excluded')) {
        return;
    }

    var block = card.data('source-exclusion-block');

    if (!block || block.data('saving') || block.is(':visible')) {
        return;
    }

    var observer = card.data('source-exclusion-observer');

    if (observer) {
        observer.disconnect();
    }

    card.removeData('source-exclusion-observer');
    card.removeData('source-exclusion-block');

    removeExampleCard(card);
}

/**
 * Загружает грамсеты при смене части речи партнёра.
 */
function initExamplePartnerGramsets(partner_select) {
    var form = partner_select.closest('form');
    var pos = form.find('[name="partner_pos_id"]');
    var gramsets = form.find('#example-search-partner-gramsets');
    var group = form.find('#example-partner-gramsets-group');
    var status = group.find('.example-partner-gramsets-status');

    if (!pos.length || !gramsets.length) {
        return;
    }

    var request = null;
    var version = 0;
    var loading = false;
    var failed = false;
    var retained_ids = [];

    function load() {
        if (!loading && !failed) {
            retained_ids = (gramsets.val() || []).map(function (id) {
                return String(id);
            });
        }
        version += 1;
        var current_version = version;

        if (request) {
            request.abort();
            request = null;
        }

        loading = false;
        failed = false;
        status.text('');

        partner_select.select2('close');

        gramsets.empty().prop('disabled', true).trigger('change');

        var pos_id = parseInt(pos.val(), 10) || 0;

        if (!pos_id) {
            retained_ids = [];
            group.hide();
            partner_select.prop('disabled', false);
            return;
        }

        loading = true;
        group.show();
        status.text(gramsets.attr('data-loading'));
        partner_select.prop('disabled', true);

        request = $.ajax({
            url: gramsets.attr('data-search-url'),
            type: 'GET',
            dataType: 'json',
            cache: false,
            data: {
                partner_pos_id: pos_id
            }
        }).done(function (result) {
            if (current_version !== version) {
                return;
            }

            if (!result || !Array.isArray(result.results)) {
                failed = true;
                status.text(gramsets.attr('data-load-error'));
                return;
            }

            result.results.forEach(function (item) {
                var selected = retained_ids.indexOf(String(item.id)) !== -1;
                gramsets.append(new Option(item.text, item.id, false, selected));
            });

            retained_ids = (gramsets.val() || []).map(function (id) {
                return String(id);
            });

            var has_options = result.results.length > 0;
            gramsets.prop('disabled', !has_options).trigger('change');
            group.toggle(has_options);
            status.text('');
        }).fail(function (xhr, text_status) {
            if (current_version !== version || text_status === 'abort') {
                return;
            }

            failed = true;
            group.show();
            status.text(gramsets.attr('data-load-error'));
        }).always(function () {
            if (current_version !== version) {
                return;
            }

            request = null;
            loading = false;
            partner_select.prop('disabled', false);
        });
    }

    pos.off('change.examplePartnerGramsets')
        .on('change.examplePartnerGramsets', load);

    gramsets.off('change.examplePartnerGramsets')
        .on('change.examplePartnerGramsets', function () {
            partner_select.select2('close');
        });

    form.off('submit.examplePartnerGramsets')
        .on('submit.examplePartnerGramsets', function (event) {
            if (!loading && !failed) {
                return;
            }

            event.preventDefault();
            group.show();

            status.text(gramsets.attr(loading ? 'data-loading' : 'data-load-error'));
        });
}