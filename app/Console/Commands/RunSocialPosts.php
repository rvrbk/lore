<?php

namespace App\Console\Commands;

use App\Services\SocialPublisher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('social:run')]
#[Description('Preview upcoming LinkedIn posts and publish the ones that are due')]
class RunSocialPosts extends Command
{
    public function handle(SocialPublisher $publisher): int
    {
        $publisher->run();

        return self::SUCCESS;
    }
}
