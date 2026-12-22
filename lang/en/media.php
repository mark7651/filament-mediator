<?php

return [
    'plural_title' => 'Media library',
    'empty' => 'The library is empty. Drag the first file here.',
    'bare' => 'The library is empty.',
    'search' => 'Search by name or description',
    'already' => 'Already chosen',
    'unused' => 'Unused',
    'nothing' => 'Nothing found. Try another search or take the filters off.',
    'drop' => 'Drop the files to upload them',
    'uploading' => 'Uploading',
    'more' => 'Show :count more',
    'newer' => 'Newer files',
    'older' => 'Older files: :count more',
    'renamed' => 'Saved',
    'copied' => 'The address is copied',
    'replaced' => 'The file is replaced',
    'refused' => [
        'in_use' => 'The file :name is used and was not deleted.',
        'skipped' => 'Used files left in place: :count',
        'type' => 'The library does not take files of this kind.',
        'kind' => 'A file can only be replaced by one of the same kind: an image by an image, a document by a document.',
        'disk' => 'The file could not be saved to the disk. Try again or contact the administrator.',
        'weight' => 'The file :name is heavier than :limit MB.',
        'pixels' => 'The image :name has more than :limit megapixels.',
        'broken' => 'The file :name is broken: the image could not be read.',
    ],
    'deleted' => 'Files deleted: :count',

    'types' => [
        'all' => 'All files',
        'image' => 'Images',
        'video' => 'Video',
        'audio' => 'Audio',
        'document' => 'Documents',
    ],

    'fields' => [
        'title' => 'Name',
        'alt' => 'Alt',
    ],

    'taken' => 'Uploaded :when',
    'standing' => '{0}unused|{1}used in one record|[2,*]used in :count records',
    'elsewhere' => '{1}and in one record more|[2,*]and in :count records more',

    'actions' => [
        'image' => 'Image',
        'view' => 'Open',
        'save' => 'Save',
        'copy' => 'Copy the address',
        'download' => 'Download',
        'next' => 'Next file',
        'previous' => 'Previous file',
        'close' => 'Close',
        'choose_many' => 'Take the selected',
        'into_text' => 'Insert into the text',
        'replace' => 'Replace the file',
        'cancel' => 'Cancel',
        'delete' => 'Delete',
        'delete_selected' => 'Delete the selected',
        'upload' => 'Upload',
    ],

    'field' => [
        'choose' => 'Choose from the library',
        'change' => 'Choose another file',
        'clear' => 'Take the file off',
        'add' => 'Add from the library',
        'remove' => 'Take this file off',
        'clear_many' => 'Take every file off',
        'refused' => 'One of the chosen files is not allowed here.',
    ],

    'delete' => [
        'heading' => 'Delete the file?',
        'heading_used' => 'The file is used',
        'heading_many' => 'Delete the selected files?',
        'description' => 'The file will be gone from the disk.',
        'in_use' => 'It cannot be deleted while :count record holds it. Take it out of the record first.|It cannot be deleted while :count records hold it. Take it out of them first.',
        'description_many' => 'Files selected: :count. Those that are used will stay, the rest will be gone from the disk.',
    ],
];
