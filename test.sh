#!/bin/sh
# Tests if your terminal handles the DECTERM "hide cursor" sequence
# written directly afer an xterm alt screen switch - it should,
# but it seems alacrity doesn't by default
# usage: sh poc.sh same|split
mode="${1:-same}"
trap 'printf "\033[?25h\033[?1049l"' EXIT
trap 'exit 0' INT TERM
case "$mode" in
  split) printf '\033[?1049h'; sleep 0.1; printf '\033[?25l' ;;  # wait 100ms between the alt screen switch and the hide cursor sequence
  before) printf '\033[?25l\033[?1049h' ;;     # hide first, then switch
  *)     printf '\033[?1049h\033[?25l' ;;                        # switch + hide in one write
esac
printf '\033[2J\033[1;1Hmode: %s -- the cursor should be hidden. Ctrl-C to quit.' "$mode"
# loop some redrawing
while :; do
  for x in 5 6 7 8 9 10 11 12; do
    printf '\033[0m\033[3;%sH#' "$x"
    sleep 0.5
  done
  printf '\033[3;5H        '
done
