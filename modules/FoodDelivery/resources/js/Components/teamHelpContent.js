export const teamHelpContent = {
  storeTeam: {
    title: 'How portal staff works',
    summary: 'Give branch managers and orders staff their own login to the restaurant portal — scoped to specific branches and roles.',
    bullets: [
      'Staff sign in at the same URL as you: /food-delivery/store/login',
      'Each member gets a role plus one or more assigned branches',
      'They only see menu items and pages allowed for their role',
      'Deactivate a member anytime to revoke portal access immediately',
    ],
    steps: [
      {
        heading: 'Add a team member',
        body: 'Enter name, email, and a temporary password. Choose a role and select which branch(es) they can manage. Share the login URL and credentials with them securely.',
      },
      {
        heading: 'Branch manager',
        body: 'Assigned to exactly one branch. Can manage orders, POS, menu, promos, branch profile, branch documents, and reports for that branch. Cannot manage team, owner documents, or payout settings.',
      },
      {
        heading: 'Area manager',
        body: 'Same permissions as a branch manager, but can be assigned to multiple branches and switch between them in the portal header.',
      },
      {
        heading: 'Orders staff',
        body: 'Limited to the Orders inbox and POS for assigned branch(es). No access to menu, profile, reports, documents, promos, or team management.',
      },
      {
        heading: 'Edit or deactivate',
        body: 'Use Edit to change role, branches, or reset password. Deactivate to block sign-in without deleting history. Reactivate by editing and checking Active.',
      },
    ],
  },
};
