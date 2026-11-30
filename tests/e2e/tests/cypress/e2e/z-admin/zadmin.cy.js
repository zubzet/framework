describe('Z-Admin Panel', () => {
    before(() => {
        cy.dbSeed();
    });

    it('LoginAs', () => {
        cy.visit("/admin/loginas");
        cy.contains("0");

        cy.visit("/admin/loginas");
        cy.contains("1");
    });

    it('Opens Z-Admin', () => {
        cy.visit("/admin/loginas");
        cy.visit("/z");

        // Layout nav buttons (in the sidebar)
        cy.query("btn-database").should("exist");
        cy.query("btn-edit-user").should("exist");
        cy.query("btn-add-user").should("exist");
        cy.query("btn-roles").should("exist");
        cy.query("btn-organizations").should("exist");
        cy.query("btn-add-organization").should("exist");

        // Dashboard cards (in the content area) link into each admin section
        cy.query("dash-database").should("have.attr", "href").and("match", /\/z\/database$/);
        cy.query("dash-maintenance").should("have.attr", "href").and("match", /\/z\/maintenance$/);
        cy.query("dash-edit-user").should("have.attr", "href").and("match", /\/z\/edit_user$/);
        cy.query("dash-add-user").should("have.attr", "href").and("match", /\/z\/add_user$/);
        cy.query("dash-roles").should("have.attr", "href").and("match", /\/z\/roles$/);
        cy.query("dash-groups").should("have.attr", "href").and("match", /\/z\/groups$/);
        cy.query("dash-organizations").should("have.attr", "href").and("match", /\/z\/organizations$/);
        cy.query("dash-add-organization").should("have.attr", "href").and("match", /\/z\/add_organization$/);
        cy.query("dash-back").should("have.attr", "href").and("match", /\/$/);
        cy.query("dash-logout").should("have.attr", "href").and("match", /\/login\/logout$/);
    });

    it('Goes into Database', () => {
        cy.visit("/admin/loginas");
        cy.visit("/z");

        // Check we are in Z-Admin and relevant buttons exit
        cy.query("btn-database").should("exist");
        cy.query("btn-database").click();

        // Check that data is imported
        cy.query("table-amount").should("exist");
        cy.query("table-amount").invoke('text').then((text) => {
            const numTables = parseInt(text);
            expect(numTables).to.be.greaterThan(0);
        });

        cy.query("row-amount").should("exist");
        cy.query("row-amount").invoke('text').then((text) => {
            const numTables = parseInt(text);
            expect(numTables).to.be.greaterThan(0);
        });

        cy.query("table-name-admin_panel_test").should("exist");
        cy.query("table-name-admin_panel_test").find("a").first().click();

        // page 1-5 should exist

        let topId;
          // top id should be different
        cy.query("row-id").first().invoke('text').then((text) => {
            topId = text;
        });
        cy.query("pagination-next").should("exist");
        cy.query("pagination-next").click();

        cy.query("row-id").first().invoke('text').then((text) => {
            expect(text).not.to.eq(topId);
            topId = text;
        });

        cy.query("pagination-previous").should("exist");
        cy.query("pagination-previous").click();

        cy.query("row-id").first().invoke('text').then((text) => {
            expect(text).not.to.eq(topId);
            topId = text;
        });

        cy.query("pagination-last").should("exist");
        cy.query("pagination-last").click();

        cy.query("row-id").first().invoke('text').then((text) => {
            expect(text).not.to.eq(topId);
            topId = text;
        });

        cy.query("pagination-first").should("exist");
        cy.query("pagination-first").click();

        cy.query("row-id").first().invoke('text').then((text) => {
            expect(text).not.to.eq(topId);
            topId = text;
        });

        cy.query("pagination-page-1").should("exist");
        cy.query("pagination-page-2").should("exist");
        cy.query("pagination-page-3").should("exist");
        cy.query("pagination-page-4").should("exist");
        cy.query("pagination-page-5").should("exist");

        cy.query("sort-by").click();
    });

    it('Goes into add User', () => {
        cy.visit("/admin/loginas");
        cy.visit("/z");

        cy.query("btn-add-user").should("exist");
        cy.query("btn-add-user").click();


        cy.form("email").should("exist");
        cy.form("password").should("exist");
        cy.get('.btn.btn-primary').should("exist");

        // ZForm has an in-flight guard (`isSending`) that drops a second
        // click while the previous AJAX is still pending. Under xdebug
        // coverage the round-trip takes 2-3s, so wait for each submit
        // before clicking again. This is due to the hash calculation.
        cy.intercept('POST', '/z/add_user').as('addUser');

        // try to create invalid user
        cy.get('.btn.btn-primary').last().click();
        cy.wait('@addUser', { timeout: 30000 });
        cy.get(".form-text.text-danger").should("exist");

        // create the actual user
        cy.form("email").type("exampleUser@domain.de");
        cy.form("password").type("examplePass");
        cy.get('.btn.btn-primary').last().click();
        cy.wait('@addUser', { timeout: 30000 }).its('response.statusCode').should('eq', 200);

        // check for error
        cy.get(".alert.sticky-top.alert-danger").should("not.exist");
        cy.get(".form-text.text-danger").should('not.be.visible');

    });

    // Validation paths in ZController::action_add_user not covered by the
    // happy-path "Goes into add User" flow above.
    describe('action_add_user (validation)', () => {
        beforeEach(() => cy.loginAs("admin"));

        function postAdd(body) {
            // hasFormData() requires the isFormData flag (set by Z.Forms).
            return cy.request({
                method: 'POST',
                url: '/z/add_user',
                form: true,
                failOnStatusCode: false,
                body: { isFormData: 1, ...body },
            }).then((res) => typeof res.body === 'string' ? JSON.parse(res.body) : res.body);
        }

        it('rejects a password under 3 characters', () => {
            // PasswordHash::create throws UnmetInputRequirements for <3 chars,
            // which the action's catch turns into a "password/filter" form error.
            postAdd({ email: 'short_pw@cypress.test', password: 'ab' }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.deep.include({ name: 'password', type: 'filter' });
            });
        });

        it('rejects an invalid email format', () => {
            postAdd({ email: 'not-an-email', password: 'goodpass' }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.deep.include({ name: 'email', type: 'filter' });
            });
        });

        it('accepts an empty email (user created without an email)', () => {
            // Empty email is intentionally allowed - the action converts "" to null.
            postAdd({ email: '', password: 'goodpass' }).then((out) => {
                expect(out.result).to.eq('success');
            });
        });
    });

    it('Goes into edit User', () => {
        cy.visit("/admin/loginas");
        cy.visit("/z");

        cy.query("btn-edit-user").should("exist");
        cy.query("btn-edit-user").click();

        cy.query("user").contains("customer@zierhut-it.de").should("exist");
        cy.query("user").contains("customer@zierhut-it.de").click();

        cy.form("email").should("exist");

    });

    // Validation + mutation paths in ZController::action_edit_user not covered
    // by the form-rendering "Goes into edit User" smoke test above.
    describe('action_edit_user (mutations)', () => {
        beforeEach(() => cy.loginAs("admin"));

        function postEdit(userId, body) {
            // hasFormData() requires the isFormData flag (set by Z.Forms).
            return cy.request({
                method: 'POST',
                url: `/z/edit_user/${userId}`,
                form: true,
                failOnStatusCode: false,
                body: { isFormData: 1, ...body },
            }).then((res) => typeof res.body === 'string' ? JSON.parse(res.body) : res.body);
        }

        it('updates the email field successfully', () => {
            // Use user 5 ("customer-new") so we don't disturb fixtures used elsewhere.
            postEdit(5, { email: 'customer-new-renamed@zierhut-it.de' }).then((out) => {
                expect(out.result).to.eq('success');
            });

            // Re-open the edit page and confirm the new email is loaded.
            cy.visit('/z/edit_user/5');
            cy.form('email').should('have.value', 'customer-new-renamed@zierhut-it.de');
        });

        it('rejects an invalid email format', () => {
            postEdit(5, { email: 'not-an-email' }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.deep.include({ name: 'email', type: 'filter' });
            });
        });

        it('rejects an email already taken by another user', () => {
            // user 1 is the admin; their email is unique to user 1.
            postEdit(5, { email: 'admin@zierhut-it.de' }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.satisfy((errs) =>
                    errs.some((e) => e.name === 'email' && e.type === 'unique')
                );
            });
        });

        it('adds a role to the user via the roles CED', () => {
            // Add role 100 (seeded "user_byRole") to user 5 via the CED form.
            postEdit(5, {
                email: 'customer-new-renamed@zierhut-it.de',
                roles: [{ Z: 'create', role: '100' }],
            }).then((out) => {
                expect(out.result).to.eq('success');
            });

            // Verify the link exists in z_user_role via the existing user probe.
            cy.request('/user/getRoles').then(() => {
                // Direct DB probe is heavier than needed; reopen the edit page
                // and assert the role select inside the roles CED renders the
                // newly-added role 100.
                cy.visit('/z/edit_user/5');
                cy.get('select[name=role]')
                    .should('exist')
                    .find(`option[value="100"]:selected`)
                    .should('exist');
            });
        });
    });

    describe('action_edit_user (role options)', () => {
        it('offers roles and only the groups the user already holds', () => {
            cy.loginAs("admin");

            cy.request('/z/edit_user/246').its('body')
                .should('include', '"text":"zadmin_OrgAssignable"')
                .and('include', '"text":"zadmin_HeldGroup"')
                .and('not.include', '"text":"zadmin_OtherGroup"');
        });
    });

    it('Goes into roles and creates a role with a single permission', () => {
        cy.visit("/admin/loginas");
        cy.visit("/z");

        cy.query("btn-roles").should("exist");
        cy.query("btn-roles").click();
        cy.query("role-100").should("exist"); // seeded "user_byRole"
        cy.query("role-create").should("exist");
        cy.query("role-create").click();

        cy.form("name").should("exist");
        cy.form("name").type("test");
        cy.get('.btn.btn-primary').filter(':has(i.fas.fa-plus)').should('be.visible').click();
        cy.get('input[name=name]').eq(1).type('test');
        cy.get('.btn.btn-primary').last().click();
        cy.get(".form-text.text-danger").should('not.be.visible');
    });

    it('Shows a validation error when an added permission row is left empty', () => {
        cy.visit("/admin/loginas");
        cy.visit("/z");

        cy.query("btn-roles").click();
        cy.query("role-create").click();

        cy.form("name").type("test");
        cy.get('.btn.btn-primary').filter(':has(i.fas.fa-plus)').should('be.visible').click();
        cy.get('.btn.btn-primary').filter(':has(i.fas.fa-plus)').click();
        cy.get('input[name=name]').eq(1).type('test');
        cy.get('.btn.btn-primary').last().click();
        cy.get(".form-text.text-danger").should('be.visible');
    });

    // ZController::action_roles delete branch.
    describe('action_roles (delete)', () => {
        it('deactivates a role and removes it from the active list', () => {
            cy.loginAs("admin");

            // Role 245 ("zadmin_RoleDeleteTarget") is seeded specifically for
            // this test (see app/Database/seed/ZAdmin.sql). Using a dedicated
            // seed entry keeps the test independent and avoids triggering
            // earlier-test-leaves-empty-name-role collisions from createRole().
            const roleId = 245;

            cy.visit('/z/roles');
            cy.query(`role-${roleId}`).should('exist');

            cy.request({
                method: 'POST',
                url: `/z/roles/${roleId}`,
                form: true,
                body: { action: 'delete' },
            }).then((delRes) => {
                const delBody = typeof delRes.body === 'string' ? JSON.parse(delRes.body) : delRes.body;
                expect(delBody.result).to.eq('success');
            });

            cy.visit('/z/roles');
            cy.query(`role-${roleId}`).should('not.exist');

            // The deactivated role can no longer be saved
            cy.request({
                method: 'POST',
                url: `/z/roles/${roleId}`,
                form: true,
                body: { isFormData: 1, name: 'zadmin_RoleDeleteTarget', is_org_assignable: '0' },
            }).then((res) => {
                expect(JSON.parse(res.body)).to.include({ result: 'error', message: 'Role not found' });
            });
        });

        it('denies delete to users without admin.roles.delete', () => {
            cy.loginAs("customer");
            cy.request({
                method: 'POST',
                url: '/z/roles/100',
                form: true,
                failOnStatusCode: false,
                body: { action: 'delete' },
            }).then((res) => {
                expect(res.status).to.eq(403);
            });
        });
    });


    describe('action_roles (org assignable)', () => {
        beforeEach(() => cy.loginAs("admin"));

        it('saves the checkbox', () => {
            cy.visit('/z/roles/248');
            cy.intercept('POST', '/z/roles/248').as('saveRole');

            cy.form('is_org_assignable').should('be.checked').uncheck();
            cy.get('.btn.btn-primary').last().click();
            cy.wait('@saveRole');

            cy.visit('/z/roles/248');
            cy.form('is_org_assignable').should('not.be.checked');
        });

        it('only stores 0 or 1', () => {
            cy.request({
                method: 'POST',
                url: '/z/roles/248',
                form: true,
                body: { isFormData: 1, name: 'zadmin_OrgAssignable', is_org_assignable: '5' },
            }).then((res) => {
                expect(JSON.parse(res.body).formErrors).to.deep.include({ name: 'is_org_assignable', type: 'in' });
            });

            cy.request({
                method: 'POST',
                url: '/z/roles/248',
                form: true,
                body: { isFormData: 1, name: 'zadmin_OrgAssignable' },
            }).then((res) => {
                expect(JSON.parse(res.body).formErrors).to.deep.include({ name: 'is_org_assignable', type: 'required' });
            });
        });

        it('trims the name and rejects one of only spaces', () => {
            cy.request({
                method: 'POST',
                url: '/z/roles/248',
                form: true,
                body: { isFormData: 1, name: '   ', is_org_assignable: '1' },
            }).then((res) => {
                expect(JSON.parse(res.body).formErrors).to.deep.include({ name: 'name', type: 'required' });
            });

            cy.request({
                method: 'POST',
                url: '/z/roles/248',
                form: true,
                body: { isFormData: 1, name: '  zadmin_OrgAssignable  ', is_org_assignable: '1' },
            }).then((res) => {
                expect(JSON.parse(res.body).result).to.eq('success');
            });

            cy.visit('/z/roles/248');
            cy.form('name').should('have.value', 'zadmin_OrgAssignable');
        });

        it('rejects a name another role already has', () => {
            cy.request({
                method: 'POST',
                url: '/z/roles/248',
                form: true,
                body: { isFormData: 1, name: 'Admin', is_org_assignable: '1' },
            }).then((res) => {
                expect(JSON.parse(res.body).formErrors).to.deep.include({ name: 'name', type: 'unique' });
            });
        });
    });

    // ZController::action_login_as - the reason an admin may state for the sudo
    describe('action_login_as (reason)', () => {
        function sudo(query) {
            cy.request({
                url: `/z/login_as/3${query}`,
                followRedirect: false,
                failOnStatusCode: false,
            });
        }

        it('records the reason the admin stated', () => {
            cy.loginAs("admin");
            sudo('?reason=' + encodeURIComponent('Ticket #4711'));

            cy.request('/session/currentSession').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.reason).to.eq('Ticket #4711');
            });
        });

        it('falls back to a default reason when none is stated', () => {
            cy.loginAs("admin");
            sudo('');

            cy.request('/session/currentSession').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.reason).to.eq('z-admin impersonation');
            });
        });

        it('falls back when the reason is only whitespace', () => {
            cy.loginAs("admin");
            sudo('?reason=' + encodeURIComponent('   '));

            cy.request('/session/currentSession').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.reason).to.eq('z-admin impersonation');
            });
        });

        it('falls back when the reason is sent as an array', () => {
            cy.loginAs("admin");
            sudo('?reason[]=a');

            cy.request('/session/currentSession').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.reason).to.eq('z-admin impersonation');
            });
        });

        it('cuts an overlong reason to what the column takes', () => {
            cy.loginAs("admin");
            sudo('?reason=' + encodeURIComponent('R'.repeat(400)));

            cy.request('/session/currentSession').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.reason).to.have.length(255);
            });
        });

        it('sends the reason typed into the prompt on the edit user page', () => {
            cy.loginAs("admin");

            cy.visit('/z/edit_user/3', {
                onBeforeLoad(win) {
                    cy.stub(win, 'prompt').returns('Typed into the prompt');
                },
            });

            cy.contains('Login as').click();

            cy.request('/session/currentSession').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.reason).to.eq('Typed into the prompt');
            });
        });
    });


    // ZController::action_login_as
    // The admin panel's permission-checked sudo distinct from the test app's /admin/loginas
    // which is the test apps shortcut that logs in as admin directly without permission checks.
    describe('action_login_as (sudo)', () => {
        it('admin with admin.su can log in as another user; the session records execUserId', () => {
            cy.loginAs("admin");

            // Capture admin's id and the pre-sudo token so we can verify both
            // rotate after sudo and that execUserId points back at the admin.
            let adminUserId;
            let preSudoToken;
            cy.getCookie('z_login_token').then((cookie) => {
                preSudoToken = cookie.value;
            });
            cy.request('/session/whoami').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.isLoggedIn).to.eq(true);
                adminUserId = out.userId;
            });

            cy.request({
                url: '/z/login_as/3', // user 3 = customer
                followRedirect: false,
                failOnStatusCode: false,
            });

            // The cookie rotates to a fresh session token after sudo.
            cy.getCookie('z_login_token').then((cookie) => {
                expect(cookie.value, 'token rotates after sudo').to.not.eq(preSudoToken);
            });

            // The new session is for customer (userId=3); execUserId points
            // at the admin who sudoed in so an audit trail is preserved.
            cy.request('/session/whoami').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.isLoggedIn).to.eq(true);
                expect(out.userId).to.eq(3);
                expect(out.execUserId).to.eq(adminUserId);
            });

            // Logging out of a sudoed session unwinds back to the admin
            // (Response::logout calls loginAs(execUserId) when sudoed). The
            // cookie should rotate to a fresh session token, and whoami
            // should report the original admin again with no exec.
            let postSudoToken;
            cy.getCookie('z_login_token').then((cookie) => {
                postSudoToken = cookie.value;
            });

            cy.request('/login/logout');

            cy.getCookie('z_login_token').then((cookie) => {
                expect(cookie, 'cookie present after logout-unwind').to.exist;
                expect(cookie.value, 'token rotates after logout').to.not.eq(postSudoToken);
                expect(cookie.value, 'token rotates after logout').to.not.eq(preSudoToken);
            });

            cy.request('/session/whoami').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.isLoggedIn).to.eq(true);
                expect(out.userId, 'logout unwinds sudo to admin').to.eq(adminUserId);
                expect(out.execUserId, 'no longer sudoed').to.eq(adminUserId);
            });

            cy.request('/session/whoami').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.isLoggedIn).to.eq(true);
                expect(out.userId, 'logout unwinds sudo to admin').to.eq(adminUserId);
                expect(out.execUserId, 'no longer sudoed').to.eq(adminUserId);
            });
        });

        it('non-admin without admin.su gets denied', () => {
            cy.loginAs("customer");

            cy.request({
                url: '/z/login_as/1',
                failOnStatusCode: false,
            }).then((res) => {
                expect(res.status).to.eq(403);
            });
        });

        // A GET that switches the user, so a link on another site must not reach it
        it('rejects a link from another site before the sudo happens', () => {
            cy.loginAs("admin");

            [{ 'Sec-Fetch-Site': 'cross-site' }, { 'Sec-Fetch-Site': 'same-site' }].forEach((headers) => {
                ['GET', 'HEAD'].forEach((method) => {
                    cy.request({
                        method,
                        url: '/z/login_as/3',
                        headers,
                        followRedirect: false,
                        failOnStatusCode: false,
                    }).then((res) => {
                        expect(res.status, `${method} ${JSON.stringify(headers)}`).to.eq(403);
                    });
                });
            });

            cy.request('/session/whoami').then((res) => {
                const out = JSON.parse(res.body);
                expect(out.userId, 'still the admin').to.eq(1);
            });
        });
    });

    // ZController::action_groups
    // Lights up views/administration/groups.php and z_generalModel::getGroups().
    describe('action_groups (admin)', () => {
        it('renders the groups admin page for admins', () => {
            cy.loginAs("admin");
            cy.visit("/z/groups");

            // The Permission seed inserts ~30 groups (is_group=1) - the
            // template should render the heading plus a few known names.
            cy.contains('Groups');
            cy.query('group-300').should('exist').and('contain', 'group_byId');
        });

        it('a newly created group shows up in the admin list', () => {
            cy.loginAs("admin");

            // Capture the id from the probe response - earlier role-create
            // tests in this spec bump z_role auto_increment, so the id is
            // not deterministic across the suite.
            cy.request('/group/add').then((res) => {
                const body = typeof res.body === 'string' ? JSON.parse(res.body) : res.body;
                const newId = body.createdGroupDirect.id;

                cy.visit("/z/groups");
                cy.query(`group-${newId}`).should('exist').and('contain', 'group_add_NewGroup');
            });
        });

        it('a removed (inactive) group is no longer in the admin list', () => {
            cy.loginAs("admin");

            // Sanity: both seeded "group_remove*" groups show up initially.
            cy.visit("/z/groups");
            cy.query('group-309').should('exist').and('contain', 'group_remove');
            cy.query('group-310').should('exist').and('contain', 'group_removeInteraction');

            // The probe deactivates group 309 ("group_remove").
            cy.request('/group/remove');

            cy.visit("/z/groups");
            cy.query('group-309').should('not.exist');
            // Untouched group 310 still shows - proves the filter is targeted.
            cy.query('group-310').should('exist');
        });

        it('non-admin without admin.groups.list gets denied', () => {
            cy.loginAs("customer");

            cy.request({
                url: '/z/groups',
                failOnStatusCode: false,
            }).then((res) => {
                expect(res.status).to.eq(403);
            });
        });
    });

    // ZController::action_add_organization and ZController::action_organizations,
    // plus the organization select both user forms gained. Every fixture used
    // here is seeded in app/Database/seed/ZAdmin.sql, so the tests do not
    // depend on each other's order.
    describe('Organizations (admin)', () => {
        beforeEach(() => cy.loginAs("admin"));

        // hasFormData() requires the isFormData flag (set by Z.Forms).
        function postForm(url, body) {
            return cy.request({
                method: 'POST',
                url: url,
                form: true,
                failOnStatusCode: false,
                body: { isFormData: 1, ...body },
            }).then((res) => typeof res.body === 'string' ? JSON.parse(res.body) : res.body);
        }

        it('creates an organization without a group', () => {
            postForm('/z/add_organization', { name: 'zadmin_PostCreatedOrganization' }).then((out) => {
                expect(out.result).to.eq('success');
            });

            cy.visit('/z/organizations');
            cy.contains('.list-group-item', 'zadmin_PostCreatedOrganization').click();

            cy.form('name').should('have.value', 'zadmin_PostCreatedOrganization');
            cy.query('organization-group').should('not.exist');
        });

        it('creates an organization with its permission group from the form', () => {
            cy.intercept('POST', '/z/add_organization').as('addOrganization');

            cy.visit('/z/add_organization');
            cy.form('name').type('zadmin_FormCreatedOrganization');
            cy.form('create_group').check();
            cy.get('.btn.btn-primary').last().click();
            cy.wait('@addOrganization', { timeout: 30000 });

            // The group carries the organization name plus the "_Group" suffix
            // and is linked to the organization, so it shows on both pages.
            cy.visit('/z/groups');
            cy.contains('.list-group-item', 'zadmin_FormCreatedOrganization_Group').should('exist');

            cy.visit('/z/organizations');
            cy.contains('.list-group-item', 'zadmin_FormCreatedOrganization').click();
            cy.query('organization-group').should('contain', 'zadmin_FormCreatedOrganization_Group');
        });

        it('rejects create_group when a group of that name already exists', () => {
            // Group 252 is seeded as "zadmin_OrganizationDetail_Group", which is
            // exactly the name this organization would ask for.
            postForm('/z/add_organization', { name: 'zadmin_OrganizationDetail', create_group: '1' }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.deep.include({ name: 'create_group', type: 'unique' });
            });
        });

        it('rejects a name shorter than three characters', () => {
            postForm('/z/add_organization', { name: 'ab' }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.deep.include({ name: 'name', type: 'length', info: [3, 249] });
            });
        });

        it('rejects a missing name', () => {
            postForm('/z/add_organization', { name: '' }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.deep.include({ name: 'name', type: 'required' });
            });
        });

        it('shows the group and the members of an organization on its detail page', () => {
            cy.visit('/z/organizations');
            cy.query('organization-create').should('have.attr', 'href').and('match', /\/z\/add_organization$/);
            cy.query('organization-562').should('exist').and('contain', 'zadmin_OrganizationDetail');
            cy.query('organization-562').click();

            cy.form('name').should('have.value', 'zadmin_OrganizationDetail');
            cy.query('organization-group').should('contain', 'zadmin_OrganizationDetail_Group');
            cy.query('organization-user-563').should('contain', 'zpanel_organizationMember@cypress.test');
        });

        it('renames an organization', () => {
            postForm('/z/organizations/560', { name: 'zadmin_OrganizationRenamed' }).then((out) => {
                expect(out.result).to.eq('success');
            });

            cy.visit('/z/organizations/560');
            cy.form('name').should('have.value', 'zadmin_OrganizationRenamed');
        });

        it('deactivates an organization and removes it from the list', () => {
            cy.visit('/z/organizations');
            cy.query('organization-561').should('exist');

            cy.request({
                method: 'POST',
                url: '/z/organizations/561',
                form: true,
                body: { action: 'delete' },
            }).then((res) => {
                const body = typeof res.body === 'string' ? JSON.parse(res.body) : res.body;
                expect(body.result).to.eq('success');
            });

            cy.visit('/z/organizations');
            cy.query('organization-561').should('not.exist');
            // Untouched organization 562 still shows - proves the filter is targeted.
            cy.query('organization-562').should('exist');
        });

        it('reports an unknown organization instead of rendering the detail page', () => {
            cy.request('/z/organizations/999999').then((res) => {
                const body = typeof res.body === 'string' ? JSON.parse(res.body) : res.body;
                expect(body.result).to.eq('error');
            });
        });

        it('creates a user in the selected organization', () => {
            postForm('/z/add_user', {
                email: 'zpanel_organizationNewUser@cypress.test',
                password: 'goodpass',
                organization: '563',
            }).then((out) => {
                expect(out.result).to.eq('success');
            });

            cy.visit('/z/organizations/563');
            cy.contains('.list-group-item', 'zpanel_organizationNewUser@cypress.test').should('exist');
        });

        it('assigns an organization to a user and adds them to its group', () => {
            // User 564 is seeded without an organization; 563 is backed by group 253.
            postForm('/z/edit_user/564', {
                email: 'zpanel_organizationAssignTarget@cypress.test',
                organization: '563',
            }).then((out) => {
                expect(out.result).to.eq('success');
            });

            cy.visit('/z/edit_user/564');
            cy.form('organization').should('have.value', '563');
            // The group membership rides in the roles CED, which lists z_user_role.
            cy.get('select[name=role] option[value="253"]:selected').should('exist');
        });

        it('unassigns an organization and removes the user from its group', () => {
            // User 565 is seeded into organization 563 and its group 253.
            postForm('/z/edit_user/565', {
                email: 'zpanel_organizationUnassignTarget@cypress.test',
                organization: '',
            }).then((out) => {
                expect(out.result).to.eq('success');
            });

            cy.visit('/z/edit_user/565');
            cy.form('organization').should('have.value', '');
            cy.get('select[name=role] option[value="253"]:selected').should('not.exist');
        });

        it('keeps the organization when the request carries no organization field', () => {
            // User 563 is seeded into organization 562 and its group 252.
            postForm('/z/edit_user/563', {
                email: 'zpanel_organizationMember@cypress.test',
            }).then((out) => {
                expect(out.result).to.eq('success');
            });

            cy.visit('/z/edit_user/563');
            cy.form('organization').should('have.value', '562');
            cy.get('select[name=role] option[value="252"]:selected').should('exist');
        });

        it('rejects an organization that does not exist', () => {
            postForm('/z/edit_user/564', {
                email: 'zpanel_organizationAssignTarget@cypress.test',
                organization: '999999',
            }).then((out) => {
                expect(out.result).to.eq('formErrors');
                expect(out.formErrors).to.deep.include({ name: 'organization', type: 'in' });
            });
        });

        it('denies the organization pages to users without the permissions', () => {
            cy.loginAs("customer");

            cy.sendRequest('/z/organizations');
            cy.sendRequest('/z/organizations/562');
            cy.sendRequest('/z/add_organization');
        });
    });

    // Tests that assert end-state (no UI flow inside the assertion) - kept
    // at the bottom so they observe the data created by the flows above.
    describe('Post-flow assertions', () => {
        // Verifies the user created by "Goes into add User" landed in the DB.
        it('Checks that user has been created', () => {
            cy.loginAs("admin");
            cy.visit("/z");
            cy.query("btn-edit-user").click();
            cy.query("user").contains("exampleUser@domain.de").should("exist");
        });

        // ZController::action_database (csv branch) → z_adminDashboardModel::exportToCsv
        it('streams a CSV file for the requested table', () => {
            cy.loginAs("admin");

            cy.request('/z/database/admin_panel_test/csv').then((res) => {
                expect(res.status).to.eq(200);
                expect(res.headers['content-type']).to.match(/text\/csv/i);
                expect(res.headers['content-disposition'])
                    .to.match(/attachment/i);

                // Should contain CSV-formatted text - at minimum a header row
                // with comma-separated column names, plus at least one data row.
                expect(res.body).to.match(/^[^\n]+,[^\n]+/);
                expect(res.body.split(/\r?\n/).length).to.be.greaterThan(1);
            });
        });

        it('renders a CSV export button that points at the csv endpoint', () => {
            cy.loginAs("admin");
            cy.visit("/z/database/admin_panel_test");

            cy.query("btn-csv-export")
                .should("exist")
                .and("have.attr", "href")
                .and("match", /\/z\/database\/admin_panel_test\/csv$/);
        });

        it('denies CSV export to users without admin.database', () => {
            cy.loginAs("customer");

            cy.request({
                url: '/z/database/admin_panel_test/csv',
                failOnStatusCode: false,
            }).then((res) => {
                expect(res.status).to.eq(403);
            });
        });
    });

});