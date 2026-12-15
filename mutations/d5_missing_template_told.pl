s/\$record = \$DB->get_record\('tool_certificate_templates', \['id' => \$templateid\]\);/\$record = \$DB->get_record('tool_certificate_templates', ['id' => \$templateid], '*', MUST_EXIST);/;
