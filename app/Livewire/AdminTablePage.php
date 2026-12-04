<?php

namespace App\Livewire;

use App\Livewire\Concerns\AdminTable;
use Livewire\Component;

/**
 * What every admin table page extends (A4): the AdminTable list behaviour (search, sort, filters and page in the query string, ten rows a
 * page). The pages are single-file components under resources/views, which static analysis does not read, so the trait is checked here
 * (as with SettingsSection, P4-R12).
 */
abstract class AdminTablePage extends Component
{
    use AdminTable;
}
