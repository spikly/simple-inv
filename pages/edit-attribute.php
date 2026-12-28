<?php

// Changing one of its values, from the Values section below the form.
if (isset($_POST['rename_attr_value_submit'])) {
    $attribute = attributes()[queryParam('attribute_id')] ?? null;

    if ($attribute !== null) {
        redirectWith(
            'index.php?page=edit-attribute&attribute_id=' . (int)$attribute['attr_id'],
            renameAttributeValue(
                $attribute,
                is_string($_POST['attr_value_from'] ?? null) ? $_POST['attr_value_from'] : '',
                is_string($_POST['attr_value_to'] ?? null) ? $_POST['attr_value_to'] : ''
            )
        );
    }
}

taxonomyEditPage('attribute');
