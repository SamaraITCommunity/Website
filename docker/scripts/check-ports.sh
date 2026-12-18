#!/usr/bin/env bash
set -euo pipefail

ports=$("$@" config | awk '
    function emit() {
        if (setting && published ~ /^[1-9][0-9]*$/ && protocol == "tcp")
            print service, setting, host, published, target
        host = "0.0.0.0"
        published = target = ""
        protocol = "tcp"
    }
    /^  [^ ]/ {
        emit()
        service = $1
        sub(/:$/, "", service)
        setting = settings[service]
        in_ports = 0
    }
    BEGIN {
        settings["nginx"] = "WEB_PORT"
        settings["db"] = "DB_PORT"
        settings["mailhog"] = "MAILHOG_PORT"
    }
    /^    [^ ]/ { emit(); in_ports = ($1 == "ports:"); next }
    in_ports && /^      - / { emit(); sub(/^      - /, "        ") }
    in_ports && /^        / {
        gsub(/["\047]/, "", $2)
        if ($1 == "host_ip:") host = $2
        if ($1 == "published:") published = $2
        if ($1 == "target:") target = $2
        if ($1 == "protocol:") protocol = $2
    }
    END { emit() }
')

if command -v ss >/dev/null && listeners=$(ss -H -ltn | awk '{print $4}'); then
    :
elif command -v lsof >/dev/null && listeners=$(
    { lsof -nP -iTCP -sTCP:LISTEN -Fn || [ "$?" -eq 1 ]; } | awk '/^n/ {print substr($0, 2)}'
); then
    :
elif command -v netstat >/dev/null && listeners=$(netstat -an | awk '$1 ~ /^tcp/ && $6 == "LISTEN" {
    address = $4
    if (match(address, /\.[0-9]+$/))
        address = substr(address, 1, RSTART - 1) ":" substr(address, RSTART + 1)
    print address
}'); then
    :
else
    echo "Не удалось получить список локальных портов. Доступность портов проверит Docker при запуске." >&2
    exit 0
fi

has_listener() {
    awk -v host="$1" -v port="$2" '
        $0 ~ (":" port "$") {
            sub(/:[0-9]+$/, "")
            gsub(/[][]/, "")
            if ($0 == host || host == "0.0.0.0" || host == "::" || $0 == "0.0.0.0" || $0 == "::" || $0 == "*")
                found = 1
        }
        END { exit !found }
    ' <<< "$3"
}

result=0
configured=""
while read -r service setting host port target; do
    [ -n "$service" ] || continue
    if [[ "$host" == *:* ]]; then address="[$host]:$port"; else address="$host:$port"; fi
    if has_listener "$host" "$port" "$configured"; then
        echo "$service: $address конфликтует с портом другого сервиса. Измени $setting в .env." >&2
        result=1
        continue
    fi
    configured+=$'\n'"$address"
    current=$("$@" port "$service" "$target" 2>/dev/null || true)
    if printf '%s\n' "$current" | grep -Fxq -- "$address"; then
        continue
    fi
    if has_listener "$host" "$port" "$listeners"; then
        echo "$service: $address занят. Укажи свободный $setting в .env." >&2
        result=1
    fi
done <<< "$ports"

if [ "$result" -eq 0 ]; then
    echo "Конфликтов локальных портов не найдено."
fi
exit "$result"
