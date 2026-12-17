# Instructor integration contract

Future Instructor endpoints derive the instructor from the authenticated Sanctum context and enforce the active instructor role and course ownership server-side. Frontend identifiers never select another instructor’s data.

Course features receive a selected course identifier through route state or a course workspace route. The backend resolves the course and verifies ownership before reading or mutating it.

AI Quiz supports lesson, section, and course placement. Generated assessments remain drafts until instructor review and explicit approval. Student responses must not receive correct answers before grading.

Notifications are rendered in the shared header through a feature-owned integration component.
