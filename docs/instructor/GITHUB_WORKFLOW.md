# GitHub workflow

The published scaffold baseline is the common ancestor for feature/instructor-course-system and feature/instructor-ai-learning.

Developer A works on feature/instructor-course-system. Developer B works on feature/instructor-ai-learning. Shared layout changes are reviewed through the shared integration owner. Keep commits focused and use pull requests for shared changes.

After publishing, use git fetch origin and git pull --ff-only on the assigned branch. Create a branch from the published scaffold baseline if it does not exist. Never force-push.
