<?php

namespace App\Traits\Relations\BelongsToMany;

trait Toponyms
{
    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function toponyms()
    {
        $builder = $this->belongsToMany('App\Models\Topkar\Toponym');
        return $builder;
    }

    public function toponymIDs($div = '; ')
    {
        return join($div, $this->texts()->pluck('id')->toArray());
    }

    public function toponymUrls($div = '; ')
    {
        $out = [];
        foreach ($this->toponyms as $toponym) {
            $out[] = '<a href="' . config('app.topkar_url') . app()->getLocale() . '/dict/toponyms/' . $toponym->id . '">' . $toponym->name . '</a>';
        }
        return join($div, $out);
    }
}
