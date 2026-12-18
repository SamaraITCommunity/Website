#!/bin/sh
set -u

run_cycle() {
    result=0
    for task in \
        identity:send-verification-mail \
        identity:send-password-reset-mail \
        identity:send-email-change-mail \
        applications:send-decision-mail \
        profile:prune-avatars
    do
        if ! php yii "$task"; then
            printf 'Maintenance task failed: %s\n' "$task" >&2
            result=1
        fi
    done
    return "$result"
}

if [ "${1:-}" = '--once' ]; then
    run_cycle
    exit "$?"
fi

trap 'exit 0' TERM INT
while true; do
    run_cycle
    sleep 60 &
    wait "$!"
done
