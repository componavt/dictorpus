@extends('layouts.page')

@section('page_title')
{{ trans('navigation.concept_categories') }}
@stop

@section('headExtra')
    {!!Html::style('css/table.css')!!}
@stop

@section('body')        
    <p style="text-align:right">
    @if (User::checkAccess('dict.edit'))
        <a href="{{ LaravelLocalization::localizeURL('/dict/concept_category/create') }}">
    @endif
        {{ trans('messages.create_new_f') }}
    @if (User::checkAccess('dict.edit'))
        </a>
    @endif
    </p>

    <table class="table table-striped rwd-table wide-lg">
        <thead>
            <tr>
                <th>No</th>
                <th>ID</th>
                <th>{{ trans('messages.in_russian') }}</th>
                <th>{{ trans('messages.in_english') }}</th>
                <th>{{ trans('navigation.concepts') }}</th>
                @if (User::checkAccess('dict.edit'))
                <th style="min-width: 160px;">{{ trans('messages.actions') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
    @foreach($category_rows as $row)
        <?php $concept_category = $row['category']; ?>
            <tr>
                <td data-th="No">{{ $row['number'] }}</td>
                <td data-th="ID">{{ $concept_category->id }}</td>
                <td data-th="{{ trans('messages.in_russian') }}">
                    <span style="margin-left: {{ $row['depth'] * 1.25 }}em">
                        @if ($row['depth'])<span aria-hidden="true">↳</span> @endif
                        {{ $concept_category->name_ru }}
                    </span>
                </td>
                <td data-th="{{ trans('messages.in_english') }}">{{ $concept_category->name_en }}</td>
                <td data-th="{{ trans('navigation.concepts') }}">
                    @if ($row['has_children'])
                        {{ $concept_category->concepts_count }} /
                    @endif
                    <a href="{{ LaravelLocalization::localizeURL('/dict/concept') }}?search_category={{ rawurlencode((string) $concept_category->id) }}">{{ $row['branch_concepts_count'] }}</a>
                </td>
        @if (User::checkAccess('dict.edit'))
                <td data-th="{{ trans('messages.actions') }}">
        @foreach (['up' => ['fa-arrow-up', 'Выше'], 'down' => ['fa-arrow-down', 'Ниже']] as $direction => $arrow)
            {!! Form::open(['route' => ['concept_category.move', $concept_category->id],
                            'method' => 'POST', 'style' => 'display:inline']) !!}
            {!! Form::hidden('direction', $direction) !!}
            <button type="submit" class="btn btn-success btn-xs btn-detail btn-small"
                    title="{{ $arrow[1] }}" aria-label="{{ $arrow[1] }}"
                    {{ $row['can_move_'.$direction] ? '' : 'disabled' }}>
                <i class="fa {{ $arrow[0] }} fa-lg" aria-hidden="true"></i>
            </button>
            {!! Form::close() !!}
        @endforeach
                    @include('widgets.form.button._edit', [
                        'is_button'=>true, 
                        'without_text' => true, 
                        'route' => '/dict/concept_category/'.$concept_category->id.'/edit'])
                    @include('widgets.form.button._delete', [
                        'is_button'=>true, 
                        'without_text' => true, 
                        'route' => 'concept_category.destroy', 
                        'args'=>['id' => $concept_category->id]])
                </td>
        @endif
            </tr>
    @endforeach
        </tbody>
    </table>
@stop

@section('footScriptExtra')
    {!!Html::script('js/rec-delete-link.js')!!}
@stop

@section('jqueryFunc')
    recDelete('{{ trans('messages.confirm_delete') }}');
@stop


