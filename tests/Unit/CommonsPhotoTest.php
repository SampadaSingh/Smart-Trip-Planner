<?php

namespace Tests\Unit;

use App\Support\CommonsPhoto;
use Tests\TestCase;

class CommonsPhotoTest extends TestCase
{
    public function test_commons_links_become_direct_image_addresses(): void
    {
        $this->assertSame('https://upload.wikimedia.org/wikipedia/commons/thumb/0/01/NagDaha_%283544462830%29.jpg/500px-NagDaha_%283544462830%29.jpg',
            CommonsPhoto::url('https://commons.wikimedia.org/wiki/Special:FilePath/NagDaha%20%283544462830%29.jpg'));
        $this->assertSame('https://upload.wikimedia.org/wikipedia/commons/thumb/a/a9/Example.jpg/960px-Example.jpg',
            CommonsPhoto::url('https://commons.wikimedia.org/wiki/Special:FilePath/example.jpg', CommonsPhoto::LARGE));
    }

    public function test_other_addresses_are_left_alone(): void
    {
        $this->assertNull(CommonsPhoto::url(null));
        $this->assertNull(CommonsPhoto::url(''));
        $this->assertSame('https://photos.test/a.jpg', CommonsPhoto::url('https://photos.test/a.jpg'));
        $this->assertSame('https://commons.wikimedia.org/wiki/Special:FilePath/Map.svg?width=500',
            CommonsPhoto::url('https://commons.wikimedia.org/wiki/Special:FilePath/Map.svg'));
    }
}
