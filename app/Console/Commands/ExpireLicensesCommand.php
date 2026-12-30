<?php

namespace App\Console\Commands;

use App\Licensing\ExpireLicenses;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookflix:expire-licenses')]
#[Description('Unpublish the files of ended licences and warn the admins about licences that end soon')]
class ExpireLicensesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ExpireLicenses $licenses): int
    {
        ['unpublished' => $unpublished, 'warned' => $warned] = $licenses->handle();

        $this->info("Unpublished {$unpublished} file(s) of ended licences, warned about {$warned} licence(s).");

        return self::SUCCESS;
    }
}
