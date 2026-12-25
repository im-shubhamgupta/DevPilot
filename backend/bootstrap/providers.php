<?php

use App\Providers\AppServiceProvider;
use Modules\GitReview\GitReviewServiceProvider;

return [
    AppServiceProvider::class,
    // Self-contained module (D-017): routes, migrations and config live in modules/GitReview.
    GitReviewServiceProvider::class, // Like a switch
];
