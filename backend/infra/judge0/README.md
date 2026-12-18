# Local Judge0 for Programmer LMS

The Laravel API uses its database queue. Code is sent only to an authenticated Judge0 CE endpoint on 127.0.0.1. No RapidAPI subscription or Gemini request is used for grading. Run Judge0 in a dedicated disposable Linux VM. Its privileged containers must stay off the LMS host. Do not mount the repository, your profile or any host credentials in the VM.

## Windows development setup

The local VM files are outside Git under `%USERPROFILE%\ProgrammerLMS-VM\Judge0`. The prepared Ubuntu 22.04 disk and NoCloud seed ISO are machine-specific. The ISO contains a public key and copies of install.sh and compose.yaml. Keep the private key on Windows.

1. Complete the Windows restart after enabling Hyper-V. From an elevated Windows PowerShell in `backend` run `.\infra\judge0\Start-JudgeVM.ps1`. This creates or starts the isolated guest using 4 GiB RAM, two virtual processors and the Hyper-V Default Switch.
2. Allow the guest to download Docker Engine, the Compose plugin and container images. The first boot may restart **the guest** to activate cgroup v1. Find its private address with `Get-VMNetworkAdapter -VMName ProgrammerLMS-Judge0 | Select-Object -ExpandProperty IPAddresses`. Check that the address belongs to this VM before the first SSH connection.
3. From PowerShell in `backend` run `.\infra\judge0\Connect-JudgeVM.ps1 -GuestAddress <guest-ipv4>`. It retrieves only the API token, stores it in the ignored local Laravel .env and starts an SSH tunnel bound to loopback. The first SSH host key is pinned in the VM directory. Keep the tunnel PID for stopping it later. Repeat this connection step when the VM or Windows restarts.
4. Restart existing queue workers and any server that uses cached configuration. Run `php artisan judge0:check` followed by `php artisan judge0:check --smoke`. The latter sends two synthetic inputs with a fixed Python program. Only enable real student grading after it passes. Retry blocked attempts from the instructor API.
5. For diagnostics inside the guest, check `cloud-init status --long`, `systemctl status lms-judge.service`, and `sudo docker compose -f /opt/lms-judge/compose.yaml ps`. Do not share raw container logs or environment files. Use `Stop-VM -Name ProgrammerLMS-Judge0` when the guest is no longer needed.

A separate Ubuntu 22.04 VM can also use the two Linux files directly. Copy them to /opt/lms-judge, execute install.sh as root in the dedicated guest, then reboot the guest if cgroups were changed. Use a private SSH tunnel to the guest's 127.0.0.1:2358 and configure JUDGE0_TOKEN in Laravel. Keep the API, PostgreSQL and Redis off public interfaces. Treat submissions stored in the guest as sensitive and dispose of the VM data according to your retention policy.

## Grading API

All paths require the matching active Sanctum role. Submission and expiry queue grading exactly once on the transition to a closed attempt. Existing closed attempts can be queued by their instructor after five minutes.

| Method | Endpoint | Response |
| --- | --- | --- |
| GET | /api/courses/{course}/ai-quizzes/{quiz}/attempts/{attempt}/result | 409 before submission, 202 while grading or awaiting approval, 200 with published marks |
| GET | /api/instructor/quizzes/{quiz}/attempts/{attempt}/grading | Per-question automatic marks and safe case outcomes, including a reason when blocked |
| POST | /api/instructor/quizzes/{quiz}/attempts/{attempt}/grading/retry | 202 for blocked or stale grading, 409 for active or finalized work |

MCQ and Boolean answers use strict values. Block order must match exactly. Output comparison normalizes line endings and ignores one final newline. Blank answers get zero. Fill, write and debug questions run two equally weighted tests for the reference and the student's program. A faulty reference, unsupported language or unavailable sandbox blocks publication. A compile error or runtime error in the student's code counts as a failed case only after the reference passes. Grades use the original attempt configuration and the same rounded integer percentage as fixed quizzes.

Supported CE mappings include Python 3, JavaScript, TypeScript, Java, PHP, C, C++, C#, Go, Ruby and Rust. The smoke test covers Python. Verify other language runtimes and resource limits in the guest before assigning them.

See [Judge0 CE deployment](https://github.com/judge0/judge0/releases/tag/v1.13.1), [Judge0 API](https://ce.judge0.com/) and [Docker Engine for Ubuntu](https://docs.docker.com/engine/install/ubuntu/).
