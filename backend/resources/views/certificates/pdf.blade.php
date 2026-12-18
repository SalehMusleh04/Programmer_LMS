<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $certificate->certificate_code }}</title>
<style>
  /* dompdf: no flexbox / grid -> we use simple blocks, tables and absolute positions */
  @page { margin: 0; }
  body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #16324f; }

  .page { position: relative; width: 297mm; height: 210mm; background: #f6fafb; }

  /* outer teal frame + inner navy line (like the home hero frame) */
  .frame { position: absolute; top: 10mm; left: 10mm; right: 10mm; bottom: 10mm; border: 3mm solid #2f7f8f; border-radius: 6mm; }
  .frame-inner { position: absolute; top: 15mm; left: 15mm; right: 15mm; bottom: 15mm; border: 0.6mm solid #16324f; border-radius: 4mm; }

  /* peach corner circles */
  .dot { position: absolute; width: 40mm; height: 40mm; border-radius: 20mm; background: #f0b99a; }
  .dot.a { top: -14mm; right: -14mm; }
  .dot.b { bottom: -14mm; left: -14mm; background: #7fb2b5; }

  .content { position: absolute; top: 28mm; left: 30mm; right: 30mm; text-align: center; }
  .logo { font-size: 13pt; font-weight: bold; color: #2f7f8f; letter-spacing: 1px; }
  .title { margin: 8mm 0 0; font-size: 34pt; font-weight: bold; letter-spacing: 3px; }
  .subtitle { margin: 1mm 0 0; font-size: 12pt; color: #e49b74; letter-spacing: 6px; text-transform: uppercase; }
  .given { margin: 10mm 0 0; font-size: 11pt; color: #64748b; }
  .name { margin: 3mm auto 0; padding-bottom: 2mm; width: 70%; font-size: 28pt; font-weight: bold; border-bottom: 0.5mm solid #f0b99a; }
  .for { margin: 6mm 0 0; font-size: 11pt; color: #64748b; }
  .course { margin: 2mm 0 0; font-size: 18pt; font-weight: bold; color: #2f7f8f; }

  .bottom { position: absolute; bottom: 26mm; left: 30mm; right: 30mm; }
  .bottom table { width: 100%; border-collapse: collapse; }
  .bottom td { width: 33%; text-align: center; vertical-align: bottom; font-size: 10pt; }
  .line { margin: 0 auto 2mm; width: 55mm; border-top: 0.4mm solid #16324f; }
  .label { color: #64748b; font-size: 8.5pt; }
  .score { display: inline-block; padding: 3mm 6mm; border-radius: 6mm; background: #fdeee5; font-size: 16pt; font-weight: bold; }

  .verify { position: absolute; bottom: 17mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #64748b; }
</style>
</head>
<body>
<div class="page">
  <div class="frame"></div>
  <div class="frame-inner"></div>
  <div class="dot a"></div>
  <div class="dot b"></div>

  <div class="content">
    <div class="logo">&lt;/&gt; PROGRAMMER</div>
    <div class="title">CERTIFICATE</div>
    <div class="subtitle">of completion</div>

    <div class="given">This certificate is proudly presented to</div>
    <div class="name">{{ $certificate->user->name }}</div>

    <div class="for">for successfully completing the course</div>
    <div class="course">{{ $certificate->course->title }}</div>
  </div>

  <div class="bottom">
    <table>
      <tr>
        <td>
          <div>{{ $certificate->issued_at->format('F j, Y') }}</div>
          <div class="line"></div>
          <div class="label">Date issued</div>
        </td>
        <td>
          <div class="score">{{ $certificate->final_score }}%</div>
          <div class="label" style="margin-top: 2mm;">Final score</div>
        </td>
        <td>
          <div>{{ $certificate->course->instructor?->name }}</div>
          <div class="line"></div>
          <div class="label">Instructor</div>
        </td>
      </tr>
    </table>
  </div>

  <div class="verify">
    Certificate ID: <strong>{{ $certificate->certificate_code }}</strong> &nbsp;·&nbsp; Verify at {{ $verifyUrl }}
  </div>
</div>
</body>
</html>