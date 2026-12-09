<?php

namespace App\Support;

class Uploads
{
    /** Raster images only: "image/*" would also let an SVG (which can carry scripts) onto the public disk. */
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
}
