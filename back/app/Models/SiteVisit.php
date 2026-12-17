<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Une page vue du site public (voir la migration create_site_visits_table : aucune donnée personnelle). */
class SiteVisit extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
