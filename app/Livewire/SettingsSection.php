<?php

namespace App\Livewire;

use App\Livewire\Concerns\RequiresRecentPassword;
use App\Livewire\Concerns\SavesToggles;
use Livewire\Component;

/**
 * What the settings page's Livewire components extend (pages::settings.*): settings that save the moment they change (SavesToggles), and
 * actions that weaken sign-in only after a recent password confirmation (RequiresRecentPassword). The components themselves are single-file
 * components under resources/views, which static analysis does not read, so both traits are checked here.
 */
abstract class SettingsSection extends Component
{
    use RequiresRecentPassword, SavesToggles;
}
