# Changelog

Notable changes to SchainsERP, newest first. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

- **Added**
  - Several companies in one system: each has its own admin, users, roles, items and entries, and sees only its own
  - Master console (`/master/login`) to add companies and their admins, and to switch a company off
- **Changed**
  - The company name is changed in the master console, not in System Settings
  - The app's company pages accept only the own company's admin's special password
  - Consolidated Reports' "Nihaa Customer Report" is named after the signed-in company
  - Consolidated Reports: narrower figure columns, headed Grams, Touch, Wastage and Purity
- **Fixed**
  - The company name shows in the menu and on prints instead of "Company"
  - A menu group no longer closes when the company name loads

## [1.0.0-rc.1] - 2026-12-28

First formal release: a candidate for client testing. It covers all work since 22-Jul-2026.

- [Release notes for the client](docs/releases/v1.0.0-rc.1-client.md)
- [Technical release document](docs/releases/v1.0.0-rc.1-technical.md), including the conditions for go-live

### December 2026

- **Added**
  - Company pages: Customers, Employees, Customer FITEM, Completed History Report and Closing Stock
  - Wastage Report and Gold Wastage Report
  - Salary: components, pay periods and payments, linked to Cash Management
  - Dashboard in both sign-ins, with charts and reminders
  - Column choice on tables, saved for each account
  - Cash history print, and hiding of matching cash pairs
  - Cash Management buttons set by role
  - Add User on the Stocks page
- **Changed**
  - Stocks rebuilt on the old screen's layout, including its entry dialogs
  - Cash Management page and the Pay, Purchase Gold, Gold To Cash and Auto Entry forms follow the old screens
  - Consolidated Reports and Items OB & CB follow the old screens
  - Purity on Stock Out, Stock In and Stock Auto Entry is now (grams + wastage) × touch ÷ 100
  - Auto Entry counts as cash paid in every report
  - Gold To Cash books GOLD instead of item id 3, and no longer takes gold off the head, as in the old software
  - One date format throughout, and the brand theme on every page
  - Retailers page hidden
- **Fixed**
  - Wastage moved the wrong person's grams
  - Stock In entries were missing from the reports
  - FITEM In did not change balances
  - Stock Auto Entry did not save the receiver's figures
  - Out entries could exceed the stock held
- **Security**
  - Every delete asks for a password
  - Debug mode and the API documentation pages are off in production

### November 2026

- **Added**
  - Admin console with its own sign-in and special password
  - User forms by role, role status, and permissions for each user
  - Items page, Phone Book and opening balance updates
  - Item Change History and Item Conversion Group History
  - Roles History
  - Corrections for cash, gold and numeric wastage entries
- **Fixed**
  - A failed log write could undo the entry being saved

### October 2026

- **Added:** system logs, technical documents for the cash and stock modules

### September 2026

- **Added**
  - Reports: Items OB & CB, Consolidated, ID Wise, One Day Action, Metal Live and Daywise Grand
  - Token sign-in, orders, system settings and reminders
  - Deployment on Render and Vercel
- **Fixed:** switched-off users could still sign in

### July to August 2026

- **Added**
  - Project base: Laravel API and Vue frontend
  - Items, roles, users, banks and customer touch
  - Stock Out, Stock In, Item Change, Item Conversion, GMS, Numeric Wastage, FITEM and Stock Auto Entry
  - Cash In and Out, Cash To Gold, Gold To Cash, Purchase Gold and Sale Gold
  - Thermal receipt print

[1.0.0-rc.1]: https://github.com/XLevelsUp/SchainsERP/releases/tag/v1.0.0-rc.1
