import initDropdown from './dropdownMenu';

(function languageSwitcherBehavior(Drupal) {
  Drupal.behaviors.languageSwitcherDropdown = {
    attach(context) {
      initDropdown(context);
    },
  };
})(Drupal);
