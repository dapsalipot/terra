<?php

use Illuminate\Support\Facades\File;

it('says what is free wherever it says free', function () {
    $this->get('/')->assertSee('Free to sign up. List trips to 3 places free.')->assertSee('Trips to 3 places are free, with no card.');
    $this->get('/register?role=host')->assertSee('List trips to 3 places free. joinr.ph takes no cut.')
        ->assertSee('Post to 3 places free, get paid directly');
    $this->get('/login')->assertSee('List trips to 3 places free, and joinr.ph takes no cut');
    $this->get('/trips')->assertSee('Listing 3 places is free.');
});

it('leaves none of the old claims in the views', function () {
    $old = ['to list your trips', 'List your trips for free', 'No fee, no card', 'Post trips free', 'Hosting is free', 'Listing is free'];

    foreach (File::allFiles(resource_path('views')) as $file) {
        foreach ($old as $claim) {
            expect(str_contains($file->getContents(), $claim))->toBeFalse("{$file->getRelativePathname()} still says \"{$claim}\"");
        }
    }
});
