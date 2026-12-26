<?php

/*
| What the rules of App\Rules say. Not in the code, as the other texts of the panel are, because they name the field, which a translation does not have to:
| see docs/panel-language.md.
*/

return [
    'language_tag' => 'The :attribute must be one of these language tags: :tags.',
    'library_image' => 'The :attribute must be the address of an image of the media library, such as "/storage/media/photo.jpg".',
    'square_image' => 'The :attribute must be a square image of at least :side x :side pixels: this one has :width x :height.',
    'page_path' => 'The :attribute must be "/" or segments of lowercase letters, digits and hyphens, such as "/about/team", up to 255 characters.',
    'taken_path' => 'The :attribute is already used by the application.',
    'redirect_path' => 'The :attribute must be a path of the old site that starts with one "/", such as "/chi_siamo.html", in UTF-8 and up to 255 characters.',
    'redirect_query' => 'The :attribute may have no "#", and a "?" only as in "/?p=12", "/?page_id=12" or "/?cat=12". Any other query is kept and passed on by the redirect of its path.',
    'verification_code' => 'The :attribute must be only the code: what is between the quotes of content="..." in the tag, and not the tag. It has letters, digits, "-", "_" and "=".',
];
