<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    protected $fillable = ['name'];

    /**
     * Find a tag whatever the case of its name, or create it. The name is trimmed.
     */
    public static function named(string $name): self
    {
        $name = trim($name);

        return static::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? static::create(['name' => $name]);
    }
}
