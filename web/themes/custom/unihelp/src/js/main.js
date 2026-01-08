import initNav from './navigation';

(function navigationBehavior(Drupal) {
  Drupal.behaviors.uhNav = {
    attach(context) {
      initNav(context instanceof HTMLElement ? context : document);
    },
  };
})(Drupal);
