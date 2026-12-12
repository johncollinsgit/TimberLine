<?php

namespace App\Support\Tenancy;

final class WorkspacePhoto
{
    public static function path(string $slug): string
    {
        $landscapes = [
            'trajectory-brand/photos/ridgeline.webp',
            'campus-facilities/campus-media/trail.jpg',
            'images/rentals/coastal-dunes.jpg',
            'campus-facilities/campus-media/boardwalk.jpg',
            'campus-facilities/campus-media/winter.jpg',
        ];
        $workspacePhoto = 'brand/workspace-photos/'.$slug.'.webp';

        return preg_match('/^[a-z0-9-]+$/D', $slug) && is_file(public_path($workspacePhoto))
            ? $workspacePhoto
            : $landscapes[crc32($slug) % count($landscapes)];
    }
}
