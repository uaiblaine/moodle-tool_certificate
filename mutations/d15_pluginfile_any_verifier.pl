s/if \(!\$template \|\| !permission::can_download_issue\(\$template, \$issue\)\) \{/if (!\$template || !(permission::can_download_issue(\$template, \$issue) || permission::can_verify())) {/;
