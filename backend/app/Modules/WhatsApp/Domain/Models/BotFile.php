<?php

namespace App\Modules\WhatsApp\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/** A file the bot sends (the owner's PDF), stored in the database. */
class BotFile extends Model
{
    protected $table = 'whatsapp_bot_files';

    protected $fillable = ['token', 'content'];
}
