// ozet.js - Ana sayfa grafikleri ve PDF raporu
// Sunucudan gelen veriler sayfadaki SAYFA nesnesindedir.

const catData   = SAYFA.kategoriler;
const ageData   = SAYFA.yaslar;
const odaData   = SAYFA.odalar;
const dolapData = SAYFA.dolaplar;
const stats     = { total: SAYFA.toplam, risk: SAYFA.risk };

const isDark = document.documentElement.classList.contains('dark');
Chart.defaults.color       = isDark ? '#cbd5f5' : '#64748b';
Chart.defaults.borderColor = isDark ? 'rgba(148,163,184,0.35)' : 'rgba(148,163,184,0.4)';

const tooltipBg   = isDark ? '#020617' : '#f9fafb';
const tooltipText = isDark ? '#e5e7eb' : '#0f172a';
const colors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#6366f1', '#14b8a6'];

// 1. Kategori Grafiği (Doughnut)
new Chart(document.getElementById('catChart').getContext('2d'), {
    type: 'doughnut',
    data: {
        labels: Object.keys(catData),
        datasets: [{ data: Object.values(catData), backgroundColor: colors, borderWidth: 0 }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 10, color: Chart.defaults.color } },
            tooltip: { backgroundColor: tooltipBg, titleColor: tooltipText, bodyColor: tooltipText }
        }
    }
});

// 2. Yaş Grafiği (Bar)
new Chart(document.getElementById('ageChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: Object.keys(ageData),
        datasets: [{
            label: 'Ürün',
            data: Object.values(ageData),
            backgroundColor: ['#10b981', '#3b82f6', '#f59e0b', '#ef4444'],
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: Chart.defaults.color } },
            y: { ticks: { color: Chart.defaults.color } }
        }
    }
});

// 3. Oda Grafiği (Yatay Bar)
new Chart(document.getElementById('odaChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: Object.keys(odaData),
        datasets: [{ label: 'Dolap Sayısı', data: Object.values(odaData), backgroundColor: '#8b5cf6', borderRadius: 4 }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: 'y',
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: Chart.defaults.color } },
            y: { ticks: { color: Chart.defaults.color } }
        }
    }
});

// 4. Dolap Grafiği (Bar)
new Chart(document.getElementById('dolapChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: Object.keys(dolapData),
        datasets: [{ label: 'Ürün Sayısı', data: Object.values(dolapData), backgroundColor: '#f59e0b', borderRadius: 4 }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: Chart.defaults.color, maxRotation: 40, minRotation: 0 } },
            y: { ticks: { color: Chart.defaults.color } }
        }
    }
});

function generatePDF(urunler) {
    const { jsPDF } = window.jspdf;
    const doc          = new jsPDF();
    const today        = new Date().toLocaleDateString('tr-TR');
    const locationName = SAYFA.konum;

    doc.setFontSize(20);
    doc.setTextColor(41,128,185);
    doc.text(tr("StokTakip - Genel Rapor"), 14, 20);
    
    doc.setFontSize(10);
    doc.setTextColor(100);
    doc.text(tr("Tarih: ") + today, 14, 28);
    doc.text(tr("Lokasyon: ") + tr(locationName), 14, 33);
    doc.text(tr("Toplam Ürün: ") + stats.total, 14, 38);

    let yPos = 50;
    doc.setFontSize(14);
    doc.setTextColor(0);
    doc.text(tr("1. Risk Analizi"), 14, yPos);
    yPos += 8;

    if (stats.total > 0) {
        const barW      = 180;
        const expiredW  = (stats.risk.expired  / stats.total) * barW;
        const criticalW = (stats.risk.critical / stats.total) * barW;
        const warningW  = (stats.risk.warning  / stats.total) * barW;
        const safeW     = (stats.risk.safe     / stats.total) * barW;

        let currentX = 14;
        const barH   = 5;

        if (expiredW  > 0) { doc.setFillColor(239,68,68);  doc.rect(currentX, yPos, expiredW,  barH, 'F'); currentX += expiredW; }
        if (criticalW > 0) { doc.setFillColor(249,115,22); doc.rect(currentX, yPos, criticalW, barH, 'F'); currentX += criticalW; }
        if (warningW  > 0) { doc.setFillColor(250,204,21); doc.rect(currentX, yPos, warningW,  barH, 'F'); currentX += warningW; }
        if (safeW     > 0) { doc.setFillColor(34,197,94);  doc.rect(currentX, yPos, safeW,     barH, 'F'); }
    }

    yPos += 10;
    doc.setFontSize(9);
    doc.setTextColor(80);
    doc.text(tr(`Geçmiş: ${stats.risk.expired} | Kritik: ${stats.risk.critical} | Yaklaşan: ${stats.risk.warning} | Güvenli: ${stats.risk.safe}`), 14, yPos);

    let finalY = yPos + 15;
    doc.setFontSize(14);
    doc.setTextColor(0);
    doc.text(tr("2. Ürün Listesi"), 14, finalY);

    const productRows = urunler.map(p => {
        let sktStr   = "-";
        let kalanStr = tr("Süresiz");

        if (p.expiry_date) {
            const skt   = new Date(p.expiry_date);
            const bugun = new Date();
            const fark  = Math.ceil((skt - bugun) / 86400000);

            const gun = String(skt.getDate()).padStart(2,'0');
            const ay  = String(skt.getMonth()+1).padStart(2,'0');
            const yil = skt.getFullYear();
            sktStr    = `${gun}.${ay}.${yil}`;

            kalanStr = fark + tr(" Gün");
            if (fark < 0) kalanStr = tr("GEÇMİŞ");
        }

        return [
            tr(p.name),
            tr(p.brand || ''),
            tr(p.category),
            (p.quantity ?? 0) + ' ' + tr(p.unit),
            sktStr,
            kalanStr
        ];
    });

    doc.autoTable({
        startY: finalY + 5,
        head: [[tr('Ürün'), tr('Marka'), tr('Kategori'), tr('Miktar'), tr('SKT'), tr('Durum')]],
        body: productRows,
        headStyles: { fillColor: [41,128,185], font: 'helvetica' },
        alternateRowStyles: { fillColor: [245,245,245] },
        styles: { fontSize: 8, font: 'helvetica' }
    });

    doc.save(`StokTakip_Rapor_${new Date().toISOString().slice(0,10)}.pdf`);
}

document.getElementById('pdfCard')?.addEventListener('click', () => pdfRaporu(generatePDF));
