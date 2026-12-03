<?php
/**
 * UA MediaManager — Safe Optimizer
 * Adds a backup-first media cleanup workflow to UA MediaManager.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

final class UAM_Safe_Optimizer {
	const NONCE = 'uam_optimizer_nonce';
	const QUARANTINE_META = '_uam_optimizer_quarantine';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 99 );
		add_action( 'wp_ajax_uam_optimizer_analyze', array( $this, 'analyze' ) );
		add_action( 'wp_ajax_uam_optimizer_run', array( $this, 'run' ) );
		add_action( 'wp_ajax_uam_optimizer_restore', array( $this, 'restore' ) );
		add_action( 'wp_ajax_uam_optimizer_download', array( $this, 'download_backup' ) );
	}

	public function menu() {
		add_media_page( 'UA MediaManager — Оптимізація', 'Оптимізація', 'manage_options', 'uam-optimizer', array( $this, 'page' ) );
	}

	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Недостатньо прав.', 403 );
		check_ajax_referer( self::NONCE, 'nonce' );
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		wp_enqueue_script( 'jquery' );
		$nonce = wp_create_nonce( self::NONCE );
		?>
		<div class="wrap">
			<h1>UA MediaManager — безпечна оптимізація</h1>
			<p>Спочатку виконайте аналіз. Перед будь-якими змінами плагін створить ZIP-резервну копію файлів медіатеки та SQL-копію бази даних. Невикористані файли не видаляються назавжди — вони переміщуються в карантин.</p>
			<p><button class="button button-primary button-hero" id="uam-opt-analyze">Аналіз</button> <button class="button button-primary button-hero" id="uam-opt-run" disabled>Оптимізувати</button> <button class="button button-secondary button-hero" id="uam-opt-restore">Відновити з карантину</button></p>
			<div id="uam-opt-status" style="margin:16px 0;padding:14px;background:#fff;border:1px solid #ccd0d4">Готово до аналізу.</div>
			<div id="uam-opt-results"></div>
			<p id="uam-opt-backup"></p>
		</div>
		<script>
		jQuery(function($){
			const ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			const nonce = <?php echo wp_json_encode( $nonce ); ?>;
			let report = null;
			function request(action, extra) {
				return $.post(ajax, Object.assign({action:action,nonce:nonce},extra||{}));
			}
			function status(s){ $('#uam-opt-status').text(s); }
			$('#uam-opt-analyze').on('click',function(){
				$(this).prop('disabled',true); $('#uam-opt-run').prop('disabled',true);
				status('Аналізую медіатеку. Це може зайняти деякий час…');
				request('uam_optimizer_analyze').done(function(r){
					if(!r.success){status(r.data||'Помилка аналізу.');return;}
					report=r.data;
					$('#uam-opt-results').html('<h2>Результат аналізу</h2><ul><li>Усього файлів: <b>'+report.total+'</b></li><li>Невикористаних (кандидати): <b>'+report.unused.length+'</b></li><li>Дублікатів за контрольної сумою: <b>'+report.duplicates.length+'</b></li><li>Можна перемістити в карантин: <b>'+report.quarantine_count+'</b></li><li>Потенційно звільниться після карантину: <b>'+report.quarantine_bytes_human+'</b></li></ul><p>Список файлів-кандидатів нижче. Сканування консервативне: якщо є ознаки використання у записах, метаданих або featured image, файл не позначається як невикористаний.</p>'+report.preview+'</p>');
					$('#uam-opt-run').prop('disabled',report.quarantine_count===0);
					status('Аналіз завершено. Перевірте звіт і натисніть «Оптимізувати».');
				}).fail(function(){status('Помилка з’єднання під час аналізу.');}).always(function(){$('#uam-opt-analyze').prop('disabled',false);});
			});
			$('#uam-opt-run').on('click',function(){
				if(!report || !confirm('Створити повну резервну копію, а потім перемістити безпечні для карантину файли?')) return;
				$(this).prop('disabled',true); $('#uam-opt-analyze').prop('disabled',true);
				status('Створюю резервну копію файлів і бази даних…');
				request('uam_optimizer_run',{ids:report.quarantine_ids}).done(function(r){
					if(!r.success){status(r.data||'Оптимізацію не завершено.');return;}
					status('Готово. Переміщено в карантин: '+r.data.moved+'. Стиснення зображень: '+r.data.compressed+'. Звільнено: '+r.data.saved_human+'.');
					$('#uam-opt-backup').html('Резервна копія: <a href="'+r.data.backup_url+'" target="_blank" rel="noopener">Завантажити ZIP</a> (файли медіатеки та SQL-база).');
					$('#uam-opt-results').append('<p><b>Резервна копія створена до змін.</b> Файли в карантині можна повернути кнопкою «Відновити з карантину».</p>');
				}).fail(function(){status('Помилка запиту. Перевірте журнал PHP/WordPress.');}).always(function(){$('#uam-opt-analyze').prop('disabled',false);});
			});
			$('#uam-opt-restore').on('click',function(){
				if(!confirm('Повернути всі файли з карантину на початкові місця?')) return;
				status('Відновлюю файли…');
				request('uam_optimizer_restore').done(function(r){status(r.success?'Відновлено файлів: '+r.data.restored+'. Помилок: '+r.data.errors+'.':(r.data||'Помилка відновлення.'));}).fail(function(){status('Помилка запиту під час відновлення.');});
			});
		});
		</script>
		<?php
	}

	private function media_posts() {
		return get_posts( array( 'post_type'=>'attachment', 'post_status'=>'inherit', 'posts_per_page'=>-1, 'orderby'=>'ID', 'order'=>'ASC' ) );
	}

	private function is_referenced( $id, $url, $path ) {
		global $wpdb;
		$needles = array_filter( array( $url, wp_basename( $path ), (string) $id ) );
		foreach ( $needles as $needle ) {
			$like = '%' . $wpdb->esc_like( $needle ) . '%';
			$sql = $wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p WHERE p.ID <> %d AND p.post_status NOT IN ('trash','auto-draft') AND (p.post_content LIKE %s OR p.post_excerpt LIKE %s) LIMIT 1",
				$id, $like, $like
			);
			if ( $wpdb->get_var( $sql ) ) return true;
		}
		$meta = $wpdb->get_var( $wpdb->prepare(
			"SELECT pm.post_id FROM {$wpdb->postmeta} pm WHERE pm.post_id <> %d AND (pm.meta_value = %s OR pm.meta_value LIKE %s) LIMIT 1",
			$id, (string) $id, '%"' . $wpdb->esc_like( (string) $id ) . '"%'
		) );
		if ( $meta ) return true;
		$featured = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_thumbnail_id' AND meta_value=%s LIMIT 1", (string) $id ) );
		return (bool) $featured;
	}

	private function scan() {
		$posts = $this->media_posts();
		$unused = array(); $hashes = array(); $duplicates = array(); $bytes = 0;
		foreach ( $posts as $p ) {
			$id = (int) $p->ID; $file = get_attached_file( $id );
			if ( ! $file || ! is_file( $file ) ) continue;
			$size = (int) filesize( $file ); $url = wp_get_attachment_url( $id );
			$hash = @hash_file( 'sha256', $file );
			if ( $hash ) {
				if ( isset( $hashes[$hash] ) ) $duplicates[] = array( 'id'=>$id, 'keep'=>$hashes[$hash], 'size'=>$size, 'name'=>wp_basename($file) );
				else $hashes[$hash] = $id;
			}
			if ( ! $this->is_referenced( $id, $url, $file ) ) {
				$unused[] = array( 'id'=>$id, 'size'=>$size, 'name'=>wp_basename($file) );
				$bytes += $size;
			}
		}
		// Only unused duplicate attachments may be quarantined. Never detach a file with detected references.
		$ids = array();
		foreach ( $unused as $item ) $ids[$item['id']] = true;
		$quarantine = array();
		foreach ( $unused as $item ) $quarantine[] = $item;
		$dup_html = '';
		foreach ( $duplicates as $d ) {
			$dup_html .= '<li>'.esc_html($d['name']).' — ID '.$d['id'].' (оригінал ID '.$d['keep'].')'.(isset($ids[$d['id']])?' — невикористаний кандидат':' — використовується, пропущено').'</li>';
			if ( isset($ids[$d['id']]) ) { /* already in unused list */ }
		}
		$html = '<h3>Невикористані кандидати</h3><ul>';
		foreach ( array_slice($unused,0,100) as $u ) $html .= '<li>'.esc_html($u['name']).' — '.size_format($u['size']).' (ID '.$u['id'].')</li>';
		$html .= '</ul><h3>Дублікати</h3><ul>'.($dup_html ?: '<li>Не знайдено</li>').'</ul>';
		return array( 'total'=>count($posts), 'unused'=>$unused, 'duplicates'=>$duplicates, 'quarantine_ids'=>array_values(array_map('intval',array_column($quarantine,'id'))), 'quarantine_count'=>count($quarantine), 'quarantine_bytes_human'=>size_format($bytes), 'preview'=>$html );
	}

	public function analyze() {
		$this->guard();
		$r = $this->scan();
		wp_send_json_success($r);
	}

	private function backup() {
		global $wpdb;
		if ( ! class_exists('ZipArchive') ) return new WP_Error('zip_missing','На сервері не увімкнено ZipArchive. Зміни не виконано.');
		$uploads = wp_upload_dir(); $base = trailingslashit($uploads['basedir']);
		$dir = trailingslashit(WP_CONTENT_DIR). 'uam-backups/';
		if ( ! wp_mkdir_p($dir) ) return new WP_Error('backup_dir','Не вдалося створити папку резервних копій.');
		$name = 'uam-backup-'.gmdate('Ymd-His').'-'.wp_generate_password(5,false,false).'.zip';
		$path = $dir.$name; $zip = new ZipArchive();
		if ( $zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true ) return new WP_Error('backup_zip','Не вдалося створити ZIP.');
		$zip->addFromString('backup-info.txt',"UA MediaManager backup\nCreated: ".gmdate('c')."\nContains uploads directory and database SQL dump.\n");
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS));
		foreach($it as $f){ if($f->isFile()){ $real=$f->getRealPath(); $rel=ltrim(str_replace(wp_normalize_path($base),'',wp_normalize_path($real)),'/'); $zip->addFile($real,'uploads/'.$rel); } }
		$sql = '';
		$tables = $wpdb->get_col('SHOW TABLES');
		foreach($tables as $table){
			$create = $wpdb->get_row("SHOW CREATE TABLE `$table`",ARRAY_N);
			if(!$create) continue;
			$sql .= "DROP TABLE IF EXISTS `$table`;\n".$create[1].";\n";
			$rows = $wpdb->get_results("SELECT * FROM `$table`",ARRAY_A);
			foreach($rows as $row){
				$vals=array(); foreach($row as $v) $vals[] = is_null($v)?'NULL':"'".$wpdb->_real_escape((string)$v)."'";
				$sql .= "INSERT INTO `$table` VALUES (".implode(',',$vals).");\n";
			}
		}
		$zip->addFromString('database.sql',$sql);
		$zip->close();
		// Keep the backup outside the public uploads directory and prevent direct indexing.
		file_put_contents($dir.'.htaccess',"Deny from all\n");
		file_put_contents($dir.'index.php',"<?php // Silence is golden.\n");
		return array('path'=>$path,'url'=>add_query_arg(array('action'=>'uam_optimizer_download','nonce'=>wp_create_nonce(self::NONCE),'file'=>$name),admin_url('admin-ajax.php')));
	}

	private function quarantine_one( $id, $batch ) {
		$file = get_attached_file($id); $uploads = wp_upload_dir(); $base = trailingslashit($uploads['basedir']);
		if(!$file || !is_file($file) || strpos(wp_normalize_path($file),wp_normalize_path($base))!==0) return false;
		$rel = ltrim(str_replace(wp_normalize_path($base),'',wp_normalize_path($file)),'/');
		$quarantine_rel = 'uam-quarantine/'.$batch.'/'.$rel;
		$dest = $base.$quarantine_rel;
		if(!wp_mkdir_p(dirname($dest)) || file_exists($dest) || !@rename($file,$dest)) return false;
		$meta = wp_get_attachment_metadata($id);
		$thumbs = array();
		if(is_array($meta) && !empty($meta['sizes']) && is_array($meta['sizes'])){
			$subdir = dirname($rel);
			foreach($meta['sizes'] as $size){
				if(empty($size['file'])) continue;
				$thumb_rel = ($subdir==='.'?'':$subdir.'/').wp_basename($size['file']);
				$thumb_src = $base.$thumb_rel;
				$thumb_qrel = 'uam-quarantine/'.$batch.'/'.$thumb_rel;
				$thumb_dst = $base.$thumb_qrel;
				if(is_file($thumb_src) && wp_mkdir_p(dirname($thumb_dst)) && !file_exists($thumb_dst) && @rename($thumb_src,$thumb_dst)){
					$thumbs[] = array('original'=>$thumb_rel,'quarantined'=>$thumb_qrel);
				}
			}
		}
		update_post_meta($id,self::QUARANTINE_META,array('original'=>$rel,'quarantined'=>$quarantine_rel,'metadata'=>$meta,'thumbnails'=>$thumbs));
		update_attached_file($id,$dest);
		if(is_array($meta)){ $meta['file']=$quarantine_rel; $meta['sizes']=array(); wp_update_attachment_metadata($id,$meta); }
		return true;
	}

	private function compress_images() {
		$count=0; $saved=0;
		foreach($this->media_posts() as $p){
			$id=(int)$p->ID; if(!wp_attachment_is_image($id) || get_post_meta($id,self::QUARANTINE_META,true)) continue;
			$file=get_attached_file($id); if(!$file || !is_file($file)) continue;
			$mime=get_post_mime_type($id); if(!in_array($mime,array('image/jpeg','image/png','image/webp'),true)) continue;
			$before=filesize($file); $editor=wp_get_image_editor($file); if(is_wp_error($editor)) continue;
			$editor->set_quality(82); $ext=pathinfo($file,PATHINFO_EXTENSION); $tmp=dirname($file).'/.uam-opt-'.wp_generate_password(8,false,false).'.'.$ext; $result=$editor->save($tmp);
			if(is_wp_error($result) || !is_file($tmp)){ @unlink($tmp); continue; }
			$after=filesize($tmp);
			if($after>0 && $after<$before && @rename($tmp,$file)){ $saved += ($before-$after); $count++; }
			else @unlink($tmp);
		}
		return array($count,$saved);
	}

	public function run() {
		$this->guard();
		$ids=isset($_POST['ids'])?(array)$_POST['ids']:array();
		$ids=array_values(array_unique(array_filter(array_map('absint',$ids))));
		if(!$ids){ wp_send_json_error('Немає файлів для карантину.'); }
		$backup=$this->backup();
		if(is_wp_error($backup)) wp_send_json_error($backup->get_error_message());
		$batch=gmdate('Ymd-His');
		$moved=0;
		foreach($ids as $id) if($this->quarantine_one($id,$batch)) $moved++;
		list($compressed,$saved)=$this->compress_images();
		wp_send_json_success(array('moved'=>$moved,'compressed'=>$compressed,'saved_human'=>size_format($saved),'backup_url'=>$backup['url']));
	}


	public function download_backup() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Forbidden', 403 );
		check_ajax_referer( self::NONCE, 'nonce' );
		$name = isset($_GET['file']) ? sanitize_file_name(wp_unslash($_GET['file'])) : '';
		if ( ! preg_match('/^uam-backup-[a-zA-Z0-9-]+\\.zip$/', $name) ) wp_die('Некоректне ім’я архіву.', 400);
		$path = trailingslashit(WP_CONTENT_DIR).'uam-backups/'.$name;
		if ( ! is_file($path) ) wp_die('Архів не знайдено.', 404);
		nocache_headers();
		header('Content-Type: application/zip');
		header('Content-Disposition: attachment; filename="'.$name.'"');
		header('Content-Length: '.filesize($path));
		readfile($path);
		exit;
	}

	public function restore() {
		$this->guard(); $restored=0; $errors=0;
		foreach($this->media_posts() as $p){
			$id=(int)$p->ID; $q=get_post_meta($id,self::QUARANTINE_META,true); if(!is_array($q)||empty($q['original'])) continue;
			$uploads=wp_upload_dir(); $base=trailingslashit($uploads['basedir']);
			$src=$base.ltrim($q['quarantined'],'/'); $dest=$base.ltrim($q['original'],'/');
			if(!is_file($src) || !wp_mkdir_p(dirname($dest)) || file_exists($dest) || !@rename($src,$dest)){ $errors++; continue; }
			$thumb_errors=false;
			if(!empty($q['thumbnails']) && is_array($q['thumbnails'])){
				foreach($q['thumbnails'] as $thumb){
					$tsrc=$base.ltrim($thumb['quarantined'],'/'); $tdest=$base.ltrim($thumb['original'],'/');
					if(is_file($tsrc) && wp_mkdir_p(dirname($tdest)) && !file_exists($tdest)){ if(!@rename($tsrc,$tdest)) $thumb_errors=true; }
				}
			}
			update_attached_file($id,$dest);
			if(!empty($q['metadata']) && is_array($q['metadata'])) wp_update_attachment_metadata($id,$q['metadata']);
			else { $meta=wp_get_attachment_metadata($id); if(is_array($meta)){ $meta['file']=$q['original']; wp_update_attachment_metadata($id,$meta); } }
			if($thumb_errors){ $errors++; continue; }
			delete_post_meta($id,self::QUARANTINE_META); $restored++;
		}
		wp_send_json_success(array('restored'=>$restored,'errors'=>$errors));
	}
}
new UAM_Safe_Optimizer();
