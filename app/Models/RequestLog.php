<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RequestLog extends Model
{
    protected $table = 'request_logs';

    protected $fillable = [
        'user_id',
        'ip_address',
        'method',
        'url',
        'request_body',
        'user_agent',
        'total_requests_today',
        'time_buckets'
    ];
}
