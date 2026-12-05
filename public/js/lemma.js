function validateLemma(lemma) {
    if (lemma.length === 0) {
        return { error: 'Это поле обязательно для заполнения' };
    }
    var lang_id = $('#lang_id').val();
    var pattern = /^[a-zäöüčšž’\|\-\?\s\,\;\(\)\}\{\:\.\/\[\]]+$/i;
    if (lang_id == 3) { // English
        pattern = /^[a-z\|\-\?\s\,\;\(\)\.]+$/i;
    } else if (lang_id == 2) { // Russian
        pattern = /^[а-я\|\-\?\s\,\;\(\)\.]+$/i;
    } else if (lang_id == 4) { // Proper Karelian
        pattern = /^[a-zäöüčšž’\|\-\?\s\,\;\(\)\}\{\:\.\/\[\]\\]+$/i;
    }
    if (lemma.search(pattern) === -1) {
        return { error: 'В поле содержатся недопустимые символы' };
    }
    return { valid: true };
}

// $input - jQuery объект поля ввода input
// validate - функция валидации
function validateInput($input, validate) {
    var result = validate($input.val());
    if (result.error) {
        $input.parent()
            .addClass('has-error')
            .children('.help-block')
            .text(result.error);
    } else {
        $input.parent()
            .removeClass('has-error')
            .children('.help-block')
            .text('');
    }
    return result.valid;
}
function checkLemmaForm(formSelector = 'form') {
    /*    var $signinLemma = $('#lemma').on('change keyup', function () {
            validateInput($signinLemma, validateLemma);
        });
        
        $(formSelector).on('submit', function (e) {
            var valid = validateInput($signinLemma, validateLemma);
            if (!valid) {
              $(formSelector + ' input[type=submit]').attr("disabled", true);
              e.preventDefault(); // если одно из полей не валидно, не отправляем форму
            } else {
              $(formSelector + ' input[type=submit]').attr("disabled", false);
            }
        });*/

    var $signinLemma = $('#lemma');
    // Универсальный селектор для любой submit-кнопки
    var $submitBtn = $(formSelector).find(':submit');

    function updateButtonState() {
        var isValid = validateInput($signinLemma, validateLemma);
        $submitBtn.prop('disabled', !isValid);
        /*        console.log('Button state updated: disabled =', !isValid);*/
    }

    // Обновляем при вводе
    $signinLemma.on('change keyup input', updateButtonState);

    // Проверяем сразу при инициализации
    updateButtonState();

    // Обработчик отправки — только для подстраховки
    $(formSelector).on('submit', function (e) {
        if (!validateInput($signinLemma, validateLemma)) {
            console.log('Form submission prevented: invalid data');
            e.preventDefault();
        }
    });
}

function reloadStemAffixByWordforms(el, locale) {
    var id = $(el).data('reload');

    $("#lemmaStemAffix").empty();
    $("#img-loading_stem-affix").show();
    $.ajax({
        url: '/' + locale + '/dict/lemma/' + id + '/reload_stem_affix_by_wordforms',
        type: 'GET',
        success: function (result) {
            $("#lemmaStemAffix").html(result);
            $("#img-loading_stem-affix").hide();
        },
        error: function () {
            $("#lemmaStemAffix").html('ERROR');
            $("#img-loading_stem-affix").hide();
        }
    });
}

function setStatus(id, label_id) {
    var new_status = $("#status-" + id).attr("data-new");
    var old_status = $("#status-" + id).attr("data-old");
    //console.log(new_status, old_status);    
    $.ajax({
        url: '/dict/lemma/' + id + '/' + label_id + '/set_status/' + new_status,
        type: 'GET',
        success: function (status) {
            $("#status-" + id).removeClass('status' + old_status);
            $("#status-" + id).addClass('status' + status);
            $("#status-" + id).attr("data-new", old_status);
            $("#status-" + id).attr("data-old", status);
            //console.log($("#status-"+id).attr("data-new"), $("#status-"+id).attr("data-old"));    
        },
        error: function () {
        }
    });
}

function removeLabel(lemma_id, label_id) {
    $.ajax({
        url: '/dict/lemma/' + lemma_id + '/' + label_id + '/remove_label',
        type: 'GET',
        success: function () {
            $("#row-" + lemma_id).hide();
        },
    });
}

function addLabel(lemma_id, label_id) {
    $.ajax({
        url: '/dict/lemma/' + lemma_id + '/' + label_id + '/add_label',
        type: 'GET',
        success: function () {
            $("#row-" + lemma_id).hide();
        },
    });
}

function showAudioInfo() {
    $("body").on("click", ".audio-info-caller", function (event) {
        //console.log('click');       
        event.preventDefault(); // reload event after AJAX reload
        var audio_id = $(this).attr('id');
        //console.log('info-'+audio_id);        
        $(".audio-info").hide(); // hide all open blocks
        $("#info-" + audio_id).show('slow');
    });

    $(document).mouseup(function (e) {
        var div = $(".audio-info");
        if (!div.is(e.target)
            && div.has(e.target).length === 0) {
            div.hide(); // скрываем его
        }
    });
}

function callCreatePhonetic() {
    $("#modalCreatePhonetic").modal('show');
}

function createPhonetic() {
}

function suggestTemplates(lang_id = null) {
    if (lang_id == null) {
        lang_id = $("#lang_id option:selected").val();
    }
    $.ajax({
        url: '/dict/lemma/suggest_templates',
        type: 'GET',
        data: {
            lang_id: lang_id,
            lemma: $("#lemma").val(),
            pos_id: $("#pos_id option:selected").val(),
            dialect_id: $("#wordform_dialect_id option:selected").val(),
            is_reflexive: $('#reflexive').prop('checked') ? 1 : 0,
        },
        success: function (result) {
            $("#choose_template").html(result);
            $("#modalSuggestTemplates").modal('show');
        },
        error: function () {
        }
    });
}

function insertTemplate(template) {
    $("#modalSuggestTemplates").modal('hide');
    $("#lemma").val(template);
}

function initEditExamplesUnsavedWarning(message) {
    var is_changed = false;
    var $edit_form = $('#edit_examples_form');
    var $filter_form = $('#lemma_example_filter_form');

    if (!$edit_form.length) {
        return;
    }

    $edit_form.on('change', 'select[name^="relevance["]', function () {
        is_changed = true;
    });

    $edit_form.on('submit', function () {
        is_changed = false;
    });

    $filter_form.on('submit', function () {
        if (!is_changed) {
            return true;
        }

        if (!window.confirm(message)) {
            return false;
        }

        is_changed = false;

        return true;
    });

    $(window).on('beforeunload.edit_examples', function (event) {
        if (!is_changed) {
            return;
        }

        var native_event = event.originalEvent || event;

        native_event.preventDefault();
        native_event.returnValue = message;

        return message;
    });
}

function updateExampleRelevanceStyle($select) {
    $select
        .removeClass('relevance-0 relevance-1 relevance-3 relevance-5 relevance-7 relevance-10')
        .addClass('relevance-' + $select.val());
}

function initExampleRelevanceStyles() {
    $('#edit_examples_form').on('change', '.js-example-relevance', function () {
        var $relevance_select = $(this);

        updateExampleRelevanceStyle($relevance_select);
        clearOtherExampleRelevances($relevance_select);
    });
}

function clearOtherExampleRelevances($relevance_select) {
    if (parseInt($relevance_select.val(), 10) <= 1) {
        return;
    }

    $relevance_select.closest('tr')
        .find('.js-example-relevance')
        .not($relevance_select)
        .each(function () {
            var $other_select = $(this);

            if ($other_select.val() != '0') {
                $other_select.val('0');
                updateExampleRelevanceStyle($other_select);
            }
        });
}