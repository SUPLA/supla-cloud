describe('Gas sensor', () => {
  before(() => {
    cy.task('seed:database', ['01_user.sql', '07_channel_config.sql']);
  });

  it('shows local alarm indication when the device reports it after a function change', () => {
    cy.login();
    cy.visit('/channels/1');
    cy.contains('dl', 'Sygnalizacja lokalnego alarmu').find('input[type="checkbox"]').should('not.be.checked');

    cy.intercept('PUT', '**/channels/1*').as('changeFunction');
    cy.contains('Zmień funkcję').click();
    cy.contains('Brak (kanał wyłączony)').click();
    cy.get('a.confirm').click();
    cy.wait('@changeFunction').its('response.statusCode').should('eq', 200);
    cy.contains('Wybierz funkcję').click();
    cy.contains('a', 'Czujnik gazu').click();
    cy.get('a.confirm').click();
    cy.wait('@changeFunction').its('response.statusCode').should('eq', 200);

    cy.contains('Sygnalizacja lokalnego alarmu').should('not.exist');
    // Simulate Core providing the device's configuration after the function change.
    cy.task('sql', `UPDATE supla_dev_channel SET user_config='{"invertedLogic":false,"localAlarmIndication":true}' WHERE id=1`);
    cy.contains('dl', 'Sygnalizacja lokalnego alarmu', {timeout: 20000}).find('input[type="checkbox"]').should('be.checked');
  });
});
