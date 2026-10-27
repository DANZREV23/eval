<?php
/**
 * partials/question_rows.php
 * This file is responsible for rendering only the question loop.
 * It expects $questions (mysqli_result) and $count (int) to be available.
 */

// If this is called directly via AJAX, we might need to ensure $count is set
if (!isset($count)) $count = 1;
?>

<?php if ($questions && $questions->num_rows > 0): ?>
    <?php while ($q = $questions->fetch_assoc()): ?>
        <div class="flex flex-col space-y-4 group animate-fade-in">
            <div class="flex items-start gap-3">
                <span class="flex-shrink-0 bg-slate-100 text-slate-400 text-[9px] font-black w-6 h-6 flex items-center justify-center rounded group-hover:bg-indigo-600 group-hover:text-white transition-colors mt-0.5">
                    <?= str_pad($count++, 2, '0', STR_PAD_LEFT) ?>
                </span>

                <div class="relative flex-1">
                    <div class="flex items-center gap-2">
                        <label class="text-[13px] font-bold text-slate-700 leading-snug">
                            <?= htmlspecialchars($q['question_text']) ?>
                        </label>

                        <?php if (!empty($q['description'])): ?>
                            <div class="relative flex items-center group/info">
                                <span class="cursor-help text-slate-300 hover:text-indigo-500 transition-colors text-[10px]">
                                    ⓘ
                                </span>
                                
                                <div class="absolute bottom-full left-0 mb-2 hidden group-hover/info:block w-64 p-3 bg-slate-800 text-white text-[10px] font-medium leading-relaxed rounded-lg shadow-xl z-20">
                                    <div class="text-indigo-300 font-black uppercase text-[8px] mb-1 tracking-widest">Instruction:</div>
                                    <?= htmlspecialchars($q['description']) ?>
                                    <div class="absolute top-full left-2 w-0 h-0 border-l-[6px] border-l-transparent border-r-[6px] border-r-transparent border-t-[6px] border-t-slate-800"></div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <?php for ($i = 1; $i <= 10; $i++): ?>
                    <label class="cursor-pointer">
                        <input type="radio" name="score[<?= $q['id'] ?>]" value="<?= $i ?>" required class="peer hidden">
                        <div class="w-8 h-8 flex items-center justify-center rounded-lg border-2 border-slate-100 bg-white text-[10px] font-black text-slate-300 transition-all peer-checked:bg-indigo-600 peer-checked:border-indigo-600 peer-checked:text-white peer-checked:shadow-lg peer-checked:shadow-indigo-500/30 hover:border-indigo-300">
                            <?= $i ?>
                        </div>
                    </label>
                <?php endfor; ?>
            </div>

            <textarea
                name="comment[<?= $q['id'] ?>]"
                placeholder="Specific observations for this metric..."
                class="w-full p-3 border-2 border-slate-50 rounded-xl bg-slate-50 focus:bg-white focus:ring-4 focus:ring-indigo-500/5 focus:border-indigo-500 outline-none text-[11px] transition-all min-h-[60px] resize-none shadow-inner"
            ></textarea>
        </div>
    <?php endwhile; ?>
<?php else: ?>
    <div class="col-span-full py-10 text-center border-2 border-dashed border-slate-100 rounded-xl">
        <p class="text-slate-400 font-bold uppercase text-[10px] tracking-widest">No specific metrics assigned to this subject.</p>
    </div>
<?php endif; ?>