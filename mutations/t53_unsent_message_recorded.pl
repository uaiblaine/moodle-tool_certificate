s/if \(\$owed && self::send_issue_notification\(\$issue, \$file\)\) \{/if (\$owed \&\& (self::send_issue_notification(\$issue, \$file) || true)) {/;
