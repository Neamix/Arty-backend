<?php

namespace Modules\ProjectManagment\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Select = 'select';
    case Checkbox = 'checkbox';
    case Map = 'map';
    case Date = 'date';
    case DateTime = 'datetime';
}
