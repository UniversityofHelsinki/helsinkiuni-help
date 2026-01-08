# Add [DDEV] to the prompt with green color.
# The rest of the prompt is the same as the default.
export PS1="\[\e[0;32m\][DDEV]\[\e[0m\] \[\e]0;\u@\h: \w\a\]${debian_chroot:+($debian_chroot)}\u@\h:\w\$ "
