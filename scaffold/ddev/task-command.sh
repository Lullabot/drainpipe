#!/bin/bash

## Description: Run Taskfile commands inside web container
## Usage: task
## Example: "ddev task build"
## ExecRaw: true

# ExecRaw passes each argument unchanged (ddev task drush -- sqlq "SELECT 1").
# One argument containing whitespace is the older joined form
# (ddev task "drush -- status"): split it the way DDEV did before ExecRaw.
if [ $# -eq 1 ] && [[ "$1" == *[[:space:]]* ]]; then
  eval "set -- $1"
fi

task "$@"
