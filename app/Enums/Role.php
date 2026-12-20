<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Host = 'host';
    case Member = 'member';
}
