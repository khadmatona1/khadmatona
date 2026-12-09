<?php

namespace App\Modules\SocialPublishing\Domain\Enums;

enum PostType: string
{
    case Image = 'image';
    case Carousel = 'carousel';
    case Reel = 'reel';
    case Story = 'story';
}
