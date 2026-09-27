<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sector extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name', 'code'];

    public function clients()
    {
        return $this->hasMany(Client::class);
    }

    public function loans()
    {
        return $this->hasMany(Loan::class);
    }
}