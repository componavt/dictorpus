<script id="concept-category-select-config" type="application/json"
        data-root-ids="{{ json_encode(\App\Models\Dict\ConceptCategory::getRootIds()) }}"
        data-js-url="{{ asset('js/select2.min.js') }}"
        data-css-url="{{ asset('css/select2.min.css') }}"></script>
{!! js('concept_category_selects') !!}