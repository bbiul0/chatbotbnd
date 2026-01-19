<?php
class AiChat_RAG {
    private $kb_path;

    public function __construct() {
        $this->kb_path = AICHAT_PATH . 'knowledge-base/';
    }

    public function get_context($query) {
        if (!is_dir($this->kb_path)) return "";

        $files = scandir($this->kb_path);
        $all_chunks = [];

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            
            $path = $this->kb_path . $file;
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $content = "";

            if ($ext === 'txt') {
                $content = file_get_contents($path);
            } 
            // PDF/Docx support can be added here with external libraries if needed
            
            if (!empty($content)) {
                $chunks = $this->chunk_text($content);
                foreach ($chunks as $chunk) {
                    // Pass filename ($file) for prioritization
                    $score = $this->calculate_score($query, $chunk, $file);
                    if ($score > 0) {
                        $all_chunks[] = array('text' => $chunk, 'score' => $score, 'file' => $file);
                    }
                }
            }
        }

        // Sort by score
        usort($all_chunks, function($a, $b) {
            return $b['score'] - $a['score'];
        });

        // INCREASED to Top 8 chunks (was 3) to capture more context
        $top = array_slice($all_chunks, 0, 8);
        $context = "";
        foreach ($top as $item) {
            $context .= $item['text'] . "\n\n---\n\n";
        }

        return $context;
    }

    private function chunk_text($text) {
        // Simple paragraph splitting
        $paras = preg_split('/\n\s*\n/', $text);
        $chunks = [];
        $current = "";
        
        foreach ($paras as $p) {
            // INCREASED Chunk split limit to 2000 (was 500)
            if (strlen($current) + strlen($p) > 2000) {
                $chunks[] = trim($current);
                $current = $p;
            } else {
                $current .= "\n" . $p;
            }
        }
        if (!empty($current)) $chunks[] = trim($current);
        return $chunks;
    }

    private function calculate_score($query, $chunk, $filename = '') {
        $query_lower = strtolower(trim($query));
        $chunk_lower = strtolower($chunk);
        $score = 0;

        // 1. Exact Phrase Match (+30)
        if (!empty($query_lower) && strpos($chunk_lower, $query_lower) !== false) {
            $score += 30;
        }

        // 2. Word Coverage & Frequency
        $clean_query = str_replace(array('?', '.', ',', '!', '-', '/'), ' ', $query_lower);
        $words = array_filter(explode(' ', $clean_query));
        $words = array_unique($words); 

        $matched_count = 0;
        foreach ($words as $w) {
            $w = trim($w);
            if (strlen($w) < 2) continue; 
            
            $count = substr_count($chunk_lower, $w);
            if ($count > 0) {
                $score += $count; 
                $matched_count++;
            }
        }

        // 3. Unique Terms Bonus (+10 per term)
        $score += ($matched_count * 10);

        // 4. FILE PRIORITIZATION (New Logic)
        if (!empty($filename)) {
            // Rule A: Company Profile / Sejarah
            // Words: profile, profil, perusahaan, company, tentang, about, sejarah, history
            if (strpos($filename, 'B_D_Company Profile.txt') !== false) {
                $company_keywords = ['profile', 'profil', 'perusahaan', 'company', 'tentang', 'about', 'sejarah', 'history'];
                foreach ($company_keywords as $k) {
                    if (strpos($query_lower, $k) !== false) {
                        $score += 50; 
                        break; 
                    }
                }
            }

            // Rule B: Product Overview / Daftar Produk
            // Words: daftar, list, produk, product, jenis, apa saja
            if (strpos($filename, 'B_D Product Panorama.txt') !== false) {
                $product_keywords = ['daftar', 'list', 'produk', 'product', 'jenis', 'apa saja'];
                foreach ($product_keywords as $k) {
                    if (strpos($query_lower, $k) !== false) {
                        $score += 50; 
                        break; 
                    }
                }
            }
        }

        return $score;
    }
}
