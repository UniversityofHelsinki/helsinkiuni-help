import { search as strings } from '../../i18n';

/**
 * Map role keys to translation strings.
 */
export const ROLE_LABELS = {
  applicant: strings.roleApplicant,
  student: strings.roleStudent,
  teacher: strings.roleTeacher,
  researcher: strings.roleResearcher,
  employee: strings.roleEmployee,
  other: strings.roleOther,
};

/**
 * Array of valid role option keys.
 * Derived from ROLE_LABELS object keys.
 */
export const ROLE_OPTIONS = Object.keys(ROLE_LABELS);

/**
 * Label text for the role selector component.
 */
export const ROLE_LABEL = strings.roleLabel;
