# ให้ Word จัดหน้าเอกสารแล้วบอกเลขหน้าของทุกย่อหน้า
# ใช้เลขหน้าแบบ adjusted (ค่า 1) เพราะเอกสารมีสองส่วน หน้าแรกเป็นเลขไทย/โรมัน
param(
    [Parameter(Mandatory = $true)][string]$Docx,
    [Parameter(Mandatory = $true)][string]$Out
)

$word = New-Object -ComObject Word.Application
$word.Visible = $false
$word.DisplayAlerts = 0
try {
    $doc = $word.Documents.Open($Docx, $false, $true)   # ReadOnly
    $doc.Repaginate()
    $total = $doc.ComputeStatistics(2)
    $sw = New-Object System.IO.StreamWriter($Out, $false, [System.Text.Encoding]::UTF8)
    $sw.WriteLine("#pages`t$total")
    $i = 0
    foreach ($p in $doc.Paragraphs) {
        $i++
        $t = $p.Range.Text -replace "[\r\a\x07]", ""
        $t = $t -replace "`t", " "
        $pg = $p.Range.Information(1)
        $sw.WriteLine("$i`t$pg`t$t")
    }
    $sw.Close()
    Write-Output "paragraphs=$i pages=$total"
} finally {
    if ($doc) { $doc.Close(0) }
    $word.Quit()
    [void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($word)
}
