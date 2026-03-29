<?php
/**
 * QuickPOS PDF Generator for Goods Received Voucher
 * Creates exact replica of the physical GRV book
 */

require_once 'tcpdf/tcpdf.php'; // Adjust path as needed

class PDFGenerator {
    private $pdf;
    private $currentY;
    
    public function __construct() {
        // Create new PDF document with exact measurements
        $this->pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $this->pdf->SetCreator('QuickPOS');
        $this->pdf->SetAuthor('QuickPOS System');
        $this->pdf->SetTitle('Goods Received Voucher');
        $this->pdf->SetSubject('GRV');
        $this->pdf->SetKeywords('GRV, Stock, Receipt, Voucher');
        
        // Remove default header/footer
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        
        // Set margins
        $this->pdf->SetMargins(15, 15, 15);
        $this->pdf->SetAutoPageBreak(true, 15);
        
        // Set font
        $this->pdf->SetFont('helvetica', '', 10);
    }
    
    /**
     * Generate GRV PDF
     */
    public function generateGRV($grv_data, $items, $output = 'F', $filename = null) {
        // Add a page
        $this->pdf->AddPage();
        
        // Set starting Y position
        $this->currentY = 15;
        
        // Draw the GRV exactly like your sample
        $this->drawHeader($grv_data);
        $this->drawItemsTable($items);
        $this->drawFooter($grv_data);
        
        // Generate filename if not provided
        if (!$filename) {
            $filename = 'grv_' . $grv_data['grv_number'] . '.pdf';
        }
        
        // Output PDF
        if ($output === 'F') {
            // Save to file
            $filepath = '../grv/' . $filename;
            $this->pdf->Output($filepath, 'F');
            return $filepath;
        } else {
            // Output to browser
            $this->pdf->Output($filename, $output);
        }
    }
    
    /**
     * Draw header section (matches your sample exactly)
     */
    private function drawHeader($grv_data) {
        $pdf = $this->pdf;
        
        // Title - Centered, large font
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetXY(0, $this->currentY);
        $pdf->Cell(0, 10, 'GOODS RECEIVED VOUCHER', 0, 1, 'C');
        $this->currentY += 10;
        
        // GRV Number
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetXY(0, $this->currentY);
        $pdf->Cell(0, 10, 'No.: ' . $grv_data['grv_number'], 0, 1, 'C');
        $this->currentY += 12;
        
        // Contact Information (from your sample)
        $pdf->SetFont('helvetica', '', 10);
        $contact_lines = [
            'Cell: 263 772 874 939',
            '0718 874 939',
            'Tel: 0852323966',
            'Email: sanztech45@gmail.com'
        ];
        
        foreach ($contact_lines as $line) {
            $pdf->SetX(15);
            $pdf->Cell(0, 5, $line, 0, 1);
            $this->currentY += 5;
        }
        
        // Horizontal line
        $this->currentY += 5;
        $pdf->SetLineWidth(0.5);
        $pdf->Line(15, $this->currentY, 195, $this->currentY);
        $this->currentY += 10;
        
        // Supplier and Date info
        $pdf->SetFont('helvetica', '', 11);
        $pdf->SetX(15);
        $pdf->Cell(60, 8, 'Supplier: ' . $grv_data['supplier'], 0, 0);
        $pdf->Cell(60, 8, 'Date: ' . date('d/m/Y', strtotime($grv_data['created_at'])), 0, 1);
        $this->currentY += 8;
        
        $pdf->SetX(15);
        $pdf->Cell(60, 8, 'Received By: ' . $grv_data['received_by'], 0, 1);
        $this->currentY += 10;
    }
    
    /**
     * Draw items table (matches your sample layout)
     */
    private function drawItemsTable($items) {
        $pdf = $this->pdf;
        
        // Table header - exactly like your sample
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetFillColor(240, 240, 240);
        
        // Column widths (matching your sample spacing)
        $col_widths = [30, 60, 25, 30, 35];
        $col_titles = ['PRODUCT CODE', 'DESCRIPTION', 'QTY', 'UNIT PRICE', 'AMOUNT'];
        
        // Draw header row
        $pdf->SetX(15);
        for ($i = 0; $i < count($col_titles); $i++) {
            $pdf->Cell($col_widths[$i], 10, $col_titles[$i], 1, 0, 'C', 1);
        }
        $this->currentY += 10;
        
        // Draw items
        $pdf->SetFont('helvetica', '', 10);
        $total_amount = 0;
        
        foreach ($items as $item) {
            // Check if we need a new page
            if ($this->currentY > 250) {
                $this->pdf->AddPage();
                $this->currentY = 15;
                // Redraw table header on new page
                $pdf->SetFont('helvetica', 'B', 11);
                $pdf->SetX(15);
                for ($i = 0; $i < count($col_titles); $i++) {
                    $pdf->Cell($col_widths[$i], 10, $col_titles[$i], 1, 0, 'C', 1);
                }
                $this->currentY += 10;
                $pdf->SetFont('helvetica', '', 10);
            }
            
            $pdf->SetX(15);
            
            // Product Code/SKU
            $pdf->Cell($col_widths[0], 8, $item['sku'], 1, 0, 'C');
            
            // Description (Product Name)
            // Handle long descriptions with multiline
            $description = $item['product_name'];
            if (strlen($description) > 30) {
                $description = substr($description, 0, 27) . '...';
            }
            $pdf->Cell($col_widths[1], 8, $description, 1, 0, 'L');
            
            // Quantity
            $pdf->Cell($col_widths[2], 8, $item['quantity'], 1, 0, 'C');
            
            // Unit Price
            $pdf->Cell($col_widths[3], 8, '$' . number_format($item['unit_price'], 2), 1, 0, 'R');
            
            // Amount
            $amount = $item['quantity'] * $item['unit_price'];
            $total_amount += $amount;
            $pdf->Cell($col_widths[4], 8, '$' . number_format($amount, 2), 1, 1, 'R');
            
            $this->currentY += 8;
        }
        
        // Draw total row
        $this->currentY += 5;
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->SetX(15);
        
        // Span first 3 columns
        $pdf->Cell($col_widths[0] + $col_widths[1] + $col_widths[2], 10, 'TOTAL:', 1, 0, 'R', 1);
        
        // Leave unit price column empty
        $pdf->Cell($col_widths[3], 10, '', 1, 0, 'C', 1);
        
        // Total amount
        $pdf->Cell($col_widths[4], 10, '$' . number_format($total_amount, 2), 1, 1, 'R', 1);
        
        $this->currentY += 15;
    }
    
    /**
     * Draw footer with signatures (matches your sample)
     */
    private function drawFooter($grv_data) {
        $pdf = $this->pdf;
        
        // Signature lines
        $pdf->SetFont('helvetica', '', 11);
        $this->currentY += 10;
        
        // Goods Received By
        $pdf->SetX(15);
        $pdf->Cell(80, 8, 'Goods Received By: ' . $grv_data['received_by'], 0, 1);
        $pdf->SetX(15);
        $pdf->Cell(80, 1, '', 'B', 1); // Signature line
        $this->currentY += 15;
        
        // Supervisor
        $pdf->SetX(15);
        $pdf->Cell(80, 8, 'Supervisor: ________________', 0, 1);
        $pdf->SetX(15);
        $pdf->Cell(80, 1, '', 'B', 1); // Signature line
        $this->currentY += 15;
        
        // Signature
        $pdf->SetX(15);
        $pdf->Cell(80, 8, 'Signature: __________________', 0, 1);
        $pdf->SetX(15);
        $pdf->Cell(80, 1, '', 'B', 1); // Signature line
        $this->currentY += 20;
        
        // Notes section (if any)
        if (!empty($grv_data['notes'])) {
            $pdf->SetFont('helvetica', 'I', 10);
            $pdf->SetX(15);
            $pdf->MultiCell(0, 8, 'Notes: ' . $grv_data['notes'], 0, 'L');
        }
        
        // Footer text
        $this->currentY += 10;
        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->SetX(15);
        $pdf->Cell(0, 8, 'Generated by QuickPOS on ' . date('d/m/Y H:i:s'), 0, 1, 'C');
    }
}
?>