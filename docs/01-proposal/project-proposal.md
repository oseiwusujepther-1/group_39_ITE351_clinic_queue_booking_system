# Clinic Queue Booking System

## Project Proposal

**Project:** Clinic Queue Booking System  
**Prepared by:** Group 39 – IT135  
**Repository:** `oseiwusujepther-1/clinic-queue`  
**Submission date:** November 2026

---

## Executive Summary

The Clinic Queue Booking System is a proposed web-based solution for reducing congestion, improving appointment management, and making clinic waiting times more transparent. The system enables patients to create accounts, schedule appointments, check in digitally, monitor their queue position, and receive SMS notifications. Clinic staff can manage appointments, place patients into a live queue, call the next patient, prioritize emergencies, and mark visits as served or missed.

The project addresses a common operational problem in clinics: patients may arrive without clear appointment information, while reception staff must manually coordinate bookings and queues. A centralized digital system will improve communication, reduce repetitive administrative work, and provide clinic management with structured operational records.

The initial system will use PHP, MySQL, HTML, CSS, and JavaScript. It will run in a local or hosted LAMP/XAMPP environment and integrate with the SOMAME SMS gateway for confirmations, queue updates, and patient reminders.

---

## Problem Statement

Clinic services are often managed with paper records, telephone calls, or informal physical queues. These methods can lead to:

- Crowded waiting areas and unclear queue positions.
- Duplicate or missed appointments.
- Limited information for patients outside the clinic.
- Increased workload for reception and administrative staff.
- Difficulty estimating waiting times.
- Limited records for follow-up and operational reporting.

The Clinic Queue Booking System will replace fragmented manual coordination with a structured, secure, and accessible appointment and queue workflow.

---

## Project Objectives

### Primary objectives

1. Allow patients to register, sign in, update their profiles, and manage appointments.
2. Provide appointment scheduling for multiple clinic services.
3. Create a live, daily queue beginning when patients check in.
4. Give patients an accurate queue position and estimated waiting time.
5. Enable staff to call, prioritize, serve, cancel, or mark patients as no-shows.
6. Send timely SMS confirmations and queue notifications.
7. Generate daily and patient reports for operational follow-up.

### Expected benefits

- Reduced waiting-room congestion.
- Improved transparency for patients.
- Faster and more consistent queue management.
- Fewer scheduling conflicts and missed appointments.
- Better availability of service and waiting-time information.
- Centralized records for administration and reporting.

---

## Scope

### In scope

#### Patient portal

- Account registration and authentication.
- Profile management.
- Appointment booking, editing, rescheduling, and cancellation.
- Check-in for same-day appointments.
- Queue position and estimated wait-time tracking.
- Optional secure passport-photo upload.
- SMS confirmation and queue notifications.
- Access to a patient visit report through an expiring link.

#### Staff portal

- Secure staff sign-in with role-based access.
- Appointment and patient management.
- Live view of waiting and called patients.
- Call-next-patient functionality.
- Emergency priority handling.
- Completion and no-show status updates.
- Daily clinic reporting.
- Individual patient reports.

#### Core system and infrastructure

- PHP 8.1 or later.
- MySQL or MariaDB relational database.
- Responsive HTML, CSS, and JavaScript interface.
- Password hashing and server-side validation.
- SOMAME SMS gateway integration.
- Notification and delivery-status logging.
- Database relationships and constraints.
- Automated unit tests for queue logic.

### Out of scope

The following capabilities may be considered for future releases:

- Online payment integration.
- Telemedicine consultations.
- Full hospital information-system integration.
- Multi-clinic or multi-location support.
- Native mobile applications.
- Electronic medical-record storage.
- Public production-scale hosting and support operations.

---

## Stakeholders

| Stakeholder | Interest and benefit |
|---|---|
| Patients | Easier booking, clearer waiting times, fewer unnecessary clinic visits |
| Reception staff | Faster appointment management and check-in |
| Nurses and clinicians | An organized, real-time view of patients who need attention |
| Clinic administrators | Operational reports, queue visibility, and better planning |
| Project team | Delivery of a tested, documented software engineering project |
| SOMAME | External SMS service provider |

---

## Proposed Solution

The solution is organized around four main workflows:

1. **Patient registration and appointment booking**  
   A patient creates an account, chooses an available service and time slot, and submits an appointment request.

2. **Check-in and queue creation**  
   On the appointment date, the patient checks in. The system creates a numbered queue entry and records the appointment as checked in.

3. **Queue processing**  
   Staff view active waiting and called patients. The next patient is selected according to emergency priority and queue number. Updates are logged and SMS notifications are sent where configured.

4. **Reporting and follow-up**  
   Staff mark visits as served or missed and can review daily statistics. Served patients can receive a time-limited link to view and print their visit report.

The database is designed with separate entities for patients, staff, services, appointments, queue entries, notifications, and secure patient-report links.

---

## Key Features

| Feature | Description |
|---|---|
| Secure accounts | Password-based patient and staff authentication with hashed passwords |
| Appointment management | Booking, viewing, rescheduling, and cancellation |
| Daily queue | Queue numbers reset each day and follow an ordered calling process |
| Emergency priority | Staff can move urgent cases ahead of the ordinary queue |
| Wait estimates | Waiting time is calculated from patients ahead and average service duration |
| SMS notifications | Booking confirmations, queue alerts, turn notifications, and reports |
| Staff dashboard | Live queue and appointment administration |
| Daily reports | Appointment and queue outcomes for operational review |
| Visit reports | Time-limited patient report links for printing or saving |

---

## Development Approach

The team will use Agile Scrum with three-week sprints. Each sprint will produce a usable, tested increment rather than a document-only release. Work will be managed through a prioritized product backlog with clear acceptance criteria.

### Scrum activities

- Sprint planning and goal setting.
- Short regular team check-ins.
- Feature development in shared branches.
- Pull request review and integration.
- Sprint review and stakeholder demonstration.
- Sprint retrospective and process improvement.

### Technical principles

- Reuse a small set of shared database and authentication helpers.
- Keep queue calculations in a dedicated service class.
- Validate all user input on the server.
- Protect staff actions behind authenticated staff sessions.
- Use database transactions for check-in and call-next operations.
- Record SMS attempts and delivery status.
- Test queue ordering and wait-estimation logic automatically.

---

## Roles and Responsibilities

The team will rotate designated roles every three weeks, but all members remain responsible for backlog quality, integration, testing, and final delivery.

### Project Team

| Name | GitHub username | Initial role | Role details |
|---|---|---|---|
|  Osei-wusu Jpether| oseiwusujepther-1 | Project manager | Coordinates planning, meetings, progress tracking, and stakeholder communication |
|  |  | Lead developer | Leads application architecture and implementation, including integration |
|  |  | Tester | Plans and performs testing, defect reporting, and acceptance verification |
|  |  | Documentation lead | Maintains requirements, design, test evidence, reports, and demo guidance |

The initial roles apply for the first three-week project period. The team should rotate these assignments every three weeks so that members gain experience across project coordination, development, testing, and documentation.

| Area | Responsibility |
|---|---|
| Project coordination | Planning, sprint organization, progress tracking, and stakeholder communication |
| Development | Database access, booking, queue, authentication, and SMS functionality |
| Quality assurance | Test cases, bug reporting, regression checks, and acceptance testing |
| Documentation | Requirements, design, test evidence, reports, and demo guidance |

The complete team list is maintained in the repository README.

---

## Proposed Schedule

| Phase | Main activities | Expected outcome |
|---|---|---|
| Analysis | Elicit requirements and confirm workflows | Approved scope and initial backlog |
| Design | Database, UML, interface, and security design | Technical and process specifications |
| Sprint 1 | Accounts, database setup, basic patient workflow | Registration and appointment foundation |
| Sprint 2 | Queue check-in, live queue, and staff controls | Operational queue prototype |
| Sprint 3 | SMS integration, reports, and validation | Complete feature increment |
| Integration | Cross-browser and end-to-end testing | Stable demonstration build |
| Finalization | Fixes, documentation, demonstration, and submission | Final deliverables |

---

## Requirements and Quality Criteria

### Functional acceptance criteria

- A registered patient can book an appointment for an active service.
- A patient can reschedule or cancel an eligible booking.
- A same-day appointment can be checked in once.
- Each check-in receives a unique daily queue number.
- Emergency entries are ordered ahead of ordinary entries.
- Staff can call the next patient and update its status.
- SMS configuration failures do not prevent core queue operations.
- Staff can produce a daily report.

### Non-functional acceptance criteria

- The interface is usable on desktop and common mobile screen sizes.
- Passwords are stored using PHP password hashing.
- Database writes use constraints and appropriate transactions.
- The system returns clear validation and error messages.
- Sensitive operations require an authenticated session.
- Automated tests cover queue sorting and wait-time calculations.

---

## Risk Management

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| SMS provider configuration or network failure | Medium | Medium | Log failures; preserve core system functionality; allow configuration-free testing |
| Inconsistent team availability | Medium | Medium | Use short asynchronous updates and a visible backlog |
| Integration conflicts between features | Medium | High | Feature branches, pull requests, and regular integration |
| Database or queue transaction errors | Low | High | Transactions, constraints, and targeted unit tests |
| Weak or duplicated patient validation | Medium | Medium | Server-side validation and database uniqueness constraints |
| Scope growth beyond course schedule | Medium | High | Use the stated out-of-scope list and prioritize sprint items |
| Privacy of patient records | Medium | High | Least-privilege access, hashed secrets, expiring report links, and cautious logging |

---

## Tools and Resources

- PHP 8.1+
- MySQL or MariaDB
- XAMPP or an equivalent PHP/MySQL environment
- Composer and PHPUnit
- SOMAME SMS API
- HTML, CSS, and JavaScript
- Git and GitHub
- GitHub Pull Requests for code review

---

## Success Measures

The proposal will be considered successful when the project demonstrates:

- A complete patient registration and appointment workflow.
- A reliable live queue with emergency priority.
- Staff controls for calling and completing patients.
- SMS notifications or a clearly documented and tested fallback.
- Daily and patient reporting.
- A responsive and professional interface.
- Automated tests for core queue behavior.
- Final requirements, design, test, risk, demo, and submission documentation.

---

## Conclusion

The Clinic Queue Booking System offers a practical, measurable solution to appointment and waiting-room management problems. Its initial scope is achievable for a small student team and provides a strong foundation for clinic-focused digital services. Agile Scrum will allow the team to deliver increments, obtain feedback, and control risk while retaining a clear focus on patient experience, staff efficiency, and system quality.