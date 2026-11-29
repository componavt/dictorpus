@if ($action !== 'edit')
    @include('widgets.form.formitem._text',
            ['name' => 'id',
             'attributes'=>['size' => 4],
             'title' => trans('messages.code')])
@endif

@include('widgets.form.formitem._text',
        ['name' => 'name_en',
         'title'=>trans('dict.name').' '.trans('messages.in_english')])

@include('widgets.form.formitem._text',
        ['name' => 'name_ru',
         'title'=>trans('dict.name').' '.trans('messages.in_russian')])

@if ($action === 'edit')
    <div class="form-group">
        {!! Form::label('parent_id', 'Родитель (— без родителя)') !!}
        {!! Form::select('parent_id', $parent_values, null, ['class' => 'form-control']) !!}
        @if ($errors->has('parent_id'))
            <span class="help-block">{{ $errors->first('parent_id') }}</span>
        @endif
    </div>
    <div class="form-group">
        {!! Form::label('sequence_number', 'Порядковый номер') !!}
        {!! Form::number('sequence_number', null, ['class' => 'form-control', 'min' => 0, 'max' => 65535, 'step' => 1, 'required' => true]) !!}
        @if ($errors->has('sequence_number'))
            <span class="help-block">{{ $errors->first('sequence_number') }}</span>
        @endif
    </div>
@endif

@include('widgets.form.formitem._submit', ['title' => $submit_title])
