# Process Model: Agile Scrum

## Selected model

The Clinic Queue Booking System will be developed using Agile Scrum. Scrum organizes work into short, time-boxed iterations called sprints. At the end of each sprint, the team aims to have a tested, usable increment of the system and uses feedback to decide what to do next.

The team will use three-week sprints, coordinating them with the project’s existing three-week role rotation. The team may adjust the sprint length if course deadlines or project needs require it.

## Why Scrum is suitable

The system includes several related areas, including patient account access, appointment booking, queue tracking, and clinic staff tools. The exact workflows and priorities may become clearer as the team discusses requirements and reviews early versions. Scrum allows the team to build these features incrementally and revise priorities based on feedback rather than committing to every detail before implementation begins.

Scrum also supports parallel contributions by the four team members while making integration a shared responsibility. Each member can take the lead on an agreed feature area, but the team coordinates shared interfaces, reviews one another’s changes, and tests the combined system regularly. This helps identify integration problems earlier than waiting until all features are complete.

## How the team will use Scrum

1. **Maintain a product backlog:** Record and prioritize user stories, defects, documentation, and technical tasks. Each item should have a clear outcome and acceptance criteria where practical.
2. **Plan each sprint:** Select a realistic set of high-priority backlog items, agree on the sprint goal, and identify dependencies and owners.
3. **Develop and integrate:** Work in feature branches, integrate changes through pull requests, and test features together throughout the sprint.
4. **Review the increment:** Demonstrate completed work to teammates and, when available, stakeholders. Gather feedback and add or reprioritize backlog items as needed.
5. **Reflect and improve:** Discuss what went well, what caused difficulty, and one or more improvements to try in the next sprint.

The team should hold brief regular check-ins to share progress, next steps, and blockers. These can be asynchronous when members cannot meet at the same time.

## Team responsibilities

The four members will share responsibility for the product backlog, sprint goal, quality, and delivery. A rotating coordinator can organize meetings and track blockers; a member may also coordinate priorities and clarify expected outcomes. Feature ownership can follow the proposed division in the project proposal, while code review and integration remain team responsibilities. The team will rotate its assigned roles every three weeks as stated in the README.

## Definition of done

A backlog item is considered complete when:

- It meets its agreed acceptance criteria.
- Its changes are integrated into the shared branch through the team’s review process.
- Relevant tests have been run and pass, or any known limitation is documented.
- User-facing behavior and setup or usage documentation are updated when needed.
- The team can demonstrate the completed behavior as part of the increment.

## Process justification and limitations

Scrum is appropriate for this student project because it gives a small team a straightforward structure for planning, dividing, integrating, and reviewing work. Short iterations make progress visible and provide opportunities to respond to feedback. However, Scrum does not remove the need for clear communication or upfront coordination on shared data and interfaces. The team should keep its backlog manageable, avoid taking on more work than can be completed in a sprint, and treat privacy, access control, and correctness of booking and queue data as ongoing quality concerns.